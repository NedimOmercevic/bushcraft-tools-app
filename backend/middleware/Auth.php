<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Dao\Database;
use App\Dao\UserDao;
use RuntimeException;

final class Auth
{
    public static function login(string $email, string $password): array
    {
        $dao = new UserDao();
        $record = $dao->findCredentials($email);
        if (!$record || !password_verify($password, $record['password_hash'])) {
            throw new HttpError('Invalid email or password.', 401);
        }

        $config = self::config();
        $expiry = time() + (int) ($config['expiration'] ?? 3600);
        $id = bin2hex(random_bytes(32));
        $header = self::encode('{"alg":"HS256","typ":"JWT"}');
        $payload = self::encode(json_encode(['sub' => (string) $record['id'], 'exp' => $expiry, 'jti' => $id], JSON_THROW_ON_ERROR));
        $message = "$header.$payload";
        $token = $message . '.' . self::signature($message, $config);
        $db = Database::getConnection();
        $db->exec('DELETE FROM auth_sessions WHERE expires_at <= UNIX_TIMESTAMP()');
        $statement = $db->prepare('INSERT INTO auth_sessions (id, user_id, expires_at) VALUES (?, ?, ?)');
        $statement->execute([$id, $record['id'], $expiry]);
        unset($record['password_hash']);

        return ['token' => $token, 'user' => $record];
    }

    public static function requireUser(): array
    {
        $authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
        if (!preg_match('/^Bearer ([\w-]+)\.([\w-]+)\.([\w-]+)$/Di', $authorization, $matches)
            || $matches[1] !== self::encode('{"alg":"HS256","typ":"JWT"}')
            || !hash_equals(self::signature($matches[1] . '.' . $matches[2], self::config()), $matches[3])) {
            throw new HttpError('Sign in to continue.', 401);
        }

        $claims = json_decode(base64_decode(strtr($matches[2], '-_', '+/'), true) ?: '', true);
        if (!isset($claims['exp'], $claims['sub'], $claims['jti']) || $claims['exp'] <= time()) {
            throw new HttpError('Your session has expired.', 401);
        }

        $statement = Database::getConnection()->prepare(
            'SELECT user_id FROM auth_sessions WHERE id = ? AND user_id = ? AND expires_at > UNIX_TIMESTAMP()'
        );
        $statement->execute([$claims['jti'], $claims['sub']]);
        $userId = $statement->fetchColumn();
        $user = $userId ? (new UserDao())->getById((int) $userId) : null;
        if (!$user) {
            throw new HttpError('Your session has ended.', 401);
        }
        return [$user, $claims['jti']];
    }

    public static function requireAdmin(): void
    {
        [$user] = self::requireUser();
        if ($user['role'] !== 'admin') {
            throw new HttpError('Administrator access is required.', 403);
        }
    }

    public static function logout(): array
    {
        [, $id] = self::requireUser();
        $statement = Database::getConnection()->prepare('DELETE FROM auth_sessions WHERE id = ?');
        $statement->execute([$id]);
        return ['logged_out' => true];
    }

    private static function config(): array
    {
        $config = (require __DIR__ . '/../config/config.php')['jwt'] ?? [];
        if (strlen($config['secret'] ?? '') < 32 || $config['secret'] === 'change_this_to_a_long_random_secret') {
            throw new RuntimeException('Configure a random JWT secret.');
        }
        return $config;
    }

    private static function signature(string $message, array $config): string
    {
        return self::encode(hash_hmac('sha256', $message, $config['secret'], true));
    }

    private static function encode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
