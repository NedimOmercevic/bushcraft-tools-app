<?php

declare(strict_types=1);

namespace App\Middleware;

final class RequestLog
{
    public static function start(): void
    {
        $started = microtime(true);
        register_shutdown_function(static function () use ($started): void {
            $entry = [
                'time' => gmdate(DATE_ATOM),
                'method' => $_SERVER['REQUEST_METHOD'] ?? '',
                'path' => explode('?', $_SERVER['REQUEST_URI'] ?? '', 2)[0],
                'status' => http_response_code(),
                'duration_ms' => round((microtime(true) - $started) * 1000, 1),
            ];
            self::append('info.log', $entry);
        });
    }

    public static function error(\Throwable $exception): void
    {
        self::append('error.log', [
            'time' => gmdate(DATE_ATOM),
            'type' => $exception::class,
            'code' => $exception->getCode(),
            'message' => $exception->getMessage(),
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
        ]);
    }

    private static function append(string $file, array $entry): void
    {
        $line = json_encode($entry, JSON_INVALID_UTF8_SUBSTITUTE) . PHP_EOL;
        if (!error_log($line, 3, __DIR__ . '/../logs/' . $file)) {
            error_log($line);
        }
    }
}
