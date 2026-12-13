<?php
// public/index.php — единая точка входа.

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');

require APP_PATH . '/autoload.php';
require APP_PATH . '/helpers.php';

use App\Core\Events;

if (is_api_request()) {
    send_cors_headers();
    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
        no_content();
    }
}

$router = new App\Core\Router();
require BASE_PATH . '/routes/web.php';

try {
    if (is_api_request() && !is_public_api()) {
        require_auth();
    }
    $router->dispatch($_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI']);
} catch (Throwable $e) {
    // Событие ошибки сервера
    Events::log('server_error', 'Ошибка сервера: ' . $e->getMessage(), [
        'details' => [
            'class'  => get_class($e),
            'file'   => $e->getFile(),
            'line'   => $e->getLine(),
            'method' => $_SERVER['REQUEST_METHOD'] ?? 'unknown',
            'path'   => parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH),
            'code'   => $e->getCode()
        ]
    ]);

    if (is_api_request()) {
        if ($e->getCode() === 503) {
            json_error($e->getMessage(), 503);
        }
        json_error(config('debug') ? $e->getMessage() : 'Внутренняя ошибка сервера', 500);
    }
    http_response_code(500);
    echo '<h1>500</h1><p>' . (config('debug') ? e($e->getMessage()) : 'Внутренняя ошибка сервера') . '</p>';
}