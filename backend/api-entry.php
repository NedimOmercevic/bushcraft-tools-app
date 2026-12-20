<?php

declare(strict_types=1);

require __DIR__ . '/autoload.php';
require __DIR__ . '/routes/api.php';

App\Middleware\RequestLog::start();
Flight::start();
