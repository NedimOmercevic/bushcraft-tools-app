<?php

declare(strict_types=1);

use App\Services\AccessException;
use App\Services\AuthService;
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

function respond(callable $operation, int $status = 200, string $missing = 'Record not found.'): void
{
    try {
        $result = $operation();
        if ($result === null || $result === false) {
            Flight::json(['error' => $missing], 404);
            return;
        }

        Flight::json($result === true ? ['deleted' => true] : $result, $status);
    } catch (InvalidArgumentException $exception) {
        Flight::json(['error' => $exception->getMessage()], 400);
    } catch (AccessException $exception) {
        if ($exception->getCode() === 401) {
            header('WWW-Authenticate: Bearer');
        }
        Flight::json(['error' => $exception->getMessage()], $exception->getCode());
    } catch (WeatherException $exception) {
        Flight::json(['error' => $exception->getMessage()], $exception->getCode());
    } catch (Throwable $exception) {
        error_log((string) $exception);
        Flight::json(['error' => 'An unexpected server error occurred.'], 500);
    }
}

function adminOperation(callable $operation): Closure
{
    return static function () use ($operation) {
        header('Cache-Control: no-store');
        $authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
        (new AuthService())->requireAdmin($authorization);
        return $operation();
    };
}

function registerCrudRoutes(string $path, string $service, string $entity, bool $privateReads = false): void
{
    $missing = "$entity not found.";
    $list = static fn () => (new $service())->list(Flight::request()->query->getData());
    Flight::route("GET /$path", static fn () => respond($privateReads ? adminOperation($list) : $list));
    Flight::route("POST /$path", static fn () => respond(
        adminOperation(static fn () => (new $service())->create(requestBody())), 201
    ));
    foreach (['GET', 'PUT', 'PATCH', 'DELETE'] as $method) {
        Flight::route("$method /$path/@id", static function ($id) use ($service, $method, $missing, $privateReads): void {
            $operation = static function () use ($id, $method, $service) {
                $id = Validation::integer($id, 'id');
                $handler = new $service();
                return match ($method) {
                    'GET' => $handler->find($id),
                    'DELETE' => $handler->delete($id),
                    default => $handler->update($id, requestBody(), $method === 'PUT'),
                };
            };
            respond($method === 'GET' && !$privateReads ? $operation : adminOperation($operation), 200, $missing);
        });
    }
}

Flight::map('notFound', static fn () => Flight::json(['error' => 'Endpoint not found.'], 404));

Flight::route('GET /', static fn () => respond(static fn () => [
    'name' => 'Bushcraft Tools API',
    'milestone' => 3,
    'entities' => ['users', 'categories', 'tools', 'reviews', 'favorites'],
]));

Flight::route('POST /auth/login', static function (): void {
    header('Cache-Control: no-store');
    respond(static fn () => (new AuthService())->login(requestBody()));
});

registerCrudRoutes('users', UserService::class, 'User', true);
registerCrudRoutes('categories', CategoryService::class, 'Category');
registerCrudRoutes('tools', ToolService::class, 'Tool');
registerCrudRoutes('reviews', ReviewService::class, 'Review');
registerCrudRoutes('favorites', FavoriteService::class, 'Favorite', true);

Flight::route('GET /weather', static fn () => respond(
    static fn () => (new WeatherService())->current(Flight::request()->query->city)
));
