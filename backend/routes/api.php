<?php

declare(strict_types=1);

use App\Middleware\Auth;
use App\Middleware\HttpError;
use App\Middleware\RequestLog;
use App\Services\CategoryService;
use App\Services\FavoriteService;
use App\Services\ReviewService;
use App\Services\ToolService;
use App\Services\UserService;
use App\Services\Validation;
use App\Services\WeatherException;
use App\Services\WeatherService;

function requestBody(): array
{
    return Flight::request()->data->getData();
}

function respond(callable $operation, int $status = 200): void
{
    header('Cache-Control: no-store');
    try {
        $result = $operation();
        if ($result === null || $result === false) {
            throw new HttpError('Record not found.', 404);
        }
        Flight::json($result === true ? ['deleted' => true] : $result, $status);
    } catch (InvalidArgumentException $exception) {
        Flight::json(['error' => $exception->getMessage()], 400);
    } catch (HttpError | WeatherException $exception) {
        Flight::json(['error' => $exception->getMessage()], $exception->getCode());
    } catch (Throwable $exception) {
        RequestLog::error($exception);
        Flight::json(['error' => 'An unexpected server error occurred.'], 500);
    }
}

function requireOwner(array $user, ?array $record, bool $moderation = false): void
{
    if (!$record) {
        throw new HttpError('Record not found.', 404);
    }
    if ((int) $record['user_id'] !== (int) $user['id'] && !($moderation && $user['role'] === 'admin')) {
        throw new HttpError('This record belongs to another account.', 403);
    }
}

function crud(string $path, string $service): void
{
    Flight::route("GET /$path", static fn () => respond(static function () use ($path, $service) {
        $query = Flight::request()->query->getData();
        if ($path === 'users') {
            Auth::requireAdmin();
        } elseif ($path === 'favorites') {
            [$user] = Auth::requireUser();
            if ($user['role'] !== 'admin') {
                $query['user_id'] = $user['id'];
            }
        }
        return (new $service())->list($query);
    }));
    Flight::route("POST /$path", static fn () => respond(static function () use ($path, $service) {
        $data = requestBody();
        if ($path === 'favorites' || $path === 'reviews') {
            [$user] = Auth::requireUser();
            if ($user['role'] !== 'admin') {
                $data['user_id'] = $user['id'];
            }
        } else {
            Auth::requireAdmin();
        }
        return (new $service())->create($data);
    }, 201));

    foreach (['GET', 'PUT', 'PATCH', 'DELETE'] as $method) {
        Flight::route("$method /$path/@id", static fn ($id) => respond(static function () use ($id, $method, $path, $service) {
            $id = Validation::integer($id, 'id');
            if ($path === 'users' || ($method !== 'GET' && in_array($path, ['tools', 'categories'], true))) {
                Auth::requireAdmin();
            }
            $data = requestBody();
            $handler = new $service();
            if ($path === 'favorites' || $path === 'reviews') {
                [$user] = Auth::requireUser();
                $record = $handler->find($id);
                $restricted = $path === 'favorites' || $method !== 'GET';
                if ($restricted && $user['role'] === 'admin') {
                    if (!$record) {
                        throw new HttpError('Record not found.', 404);
                    }
                } elseif ($restricted) {
                    requireOwner($user, $record);
                }
                if ($record && $user['role'] !== 'admin' && ($method === 'PUT' || $method === 'PATCH')) {
                    $data['user_id'] = $record['user_id'];
                    $data['tool_id'] = $record['tool_id'];
                }
            }

            return match ($method) {
                'GET' => $handler->find($id),
                'DELETE' => $handler->delete($id),
                default => $handler->update($id, $data, $method === 'PUT'),
            };
        }));
    }
}

Flight::map('notFound', static fn () => Flight::json(['error' => 'Endpoint not found.'], 404));
Flight::route('GET /', static fn () => respond(static fn () => ['name' => 'Bushcraft Tools API', 'milestone' => 4]));

Flight::route('POST /auth/register', static fn () => respond(static function () {
    $data = requestBody();
    $data['role'] = 'user';
    return (new UserService())->create($data);
}, 201));
Flight::route('POST /auth/login', static fn () => respond(static function () {
    $data = requestBody();
    $email = Validation::text($data['email'] ?? null, 'email', 255);
    $password = $data['password'] ?? null;
    if (!is_string($password) || strlen($password) > 72 || str_contains($password, "\0")) {
        throw new HttpError('Invalid email or password.', 401);
    }
    return Auth::login($email, $password);
}));
Flight::route('POST /auth/logout', static fn () => respond([Auth::class, 'logout']));
Flight::route('GET /me', static fn () => respond(static fn () => Auth::requireUser()[0]));
Flight::route('PATCH /me', static fn () => respond(static function () {
    [$user] = Auth::requireUser();
    $data = requestBody();
    if (isset($data['role'])) {
        throw new HttpError('Administrator access is required to change roles.', 403);
    }
    return (new UserService())->update((int) $user['id'], $data, false);
}));

crud('users', UserService::class);
crud('categories', CategoryService::class);
crud('tools', ToolService::class);
crud('reviews', ReviewService::class);
crud('favorites', FavoriteService::class);

Flight::route('GET /weather', static fn () => respond(
    static fn () => (new WeatherService())->current(Flight::request()->query->city)
));
