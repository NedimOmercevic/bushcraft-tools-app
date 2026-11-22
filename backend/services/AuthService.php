<?php

declare(strict_types=1);

namespace App\Services;

use App\Dao\UserDao;
use RuntimeException;

final class AuthService
{
    private const HEADER = 'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9';

    public function login(array $data): array
    {
        $email = Validation::text($data['email'] ?? null, 'email', 255);
        $password = $data['password'] ?? null;
        if (!is_string($password) || strlen($password) > 72 || str_contains($password, "\0")) {
            throw new AccessException('Invalid email or password.', 401);
        }

        $user = (new UserDao())->findCredentials($email);
        if (!$user || !password_verify($password, $user['password_hash'])) {
            throw new AccessException('Invalid email or password.', 401);
        }

        $config = $this->config();
        $claims = json_encode([
            'sub' => (string) $user['id'],
            'exp' => time() + $config['expiration'],
        ], JSON_THROW_ON_ERROR);
        $message = self::HEADER . '.' . self::encode($claims);

        return ['token' => $message . '.' . $this->signature($message, $config['secret'])];
    }

    public function requireAdmin(string $authorization): void
    {
        if (!preg_match('/^Bearer ([A-Za-z0-9_-]+)\.([A-Za-z0-9_-]+)\.([A-Za-z0-9_-]+)$/Di', $authorization, $parts)
            || $parts[1] !== self::HEADER
            || !hash_equals($this->signature("$parts[1].$parts[2]", $this->config()['secret']), $parts[3])) {
            throw new AccessException('A valid bearer token is required.', 401);
        }

        $payload = base64_decode(strtr($parts[2], '-_', '+/'), true);
        $claims = json_decode($payload ?: '', true);
        if (!isset($claims['sub'], $claims['exp']) || $claims['exp'] <= time()) {
            throw new AccessException('The session has expired.', 401);
        }

        $user = (new UserDao())->getById((int) $claims['sub']);
        if (!$user) {
            throw new AccessException('A valid bearer token is required.', 401);
        }
        if ($user['role'] !== 'admin') {
            throw new AccessException('Administrator access is required.', 403);
        }
    }

    private function config(): array
    {
        $path = __DIR__ . '/../config/config.php';
        $environment = is_readable($path) ? require $path : [];
        $config = $environment['jwt'] ?? [];
        $secret = $config['secret'] ?? '';
        $expiration = $config['expiration'] ?? 3600;
        if (strlen($secret) < 32 || $secret === 'change_this_to_a_long_random_secret'
            || !is_int($expiration) || $expiration <= 0) {
            throw new RuntimeException('Configure a random JWT secret and positive expiration.');
        }
        return ['secret' => $secret, 'expiration' => $expiration];
    }

    private function signature(string $message, string $secret): string
    {
        return self::encode(hash_hmac('sha256', $message, $secret, true));
    }

    private static function encode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
