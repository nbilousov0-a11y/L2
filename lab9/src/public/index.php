<?php
require_once dirname(__DIR__) . '/app/helpers.php';
require_once __DIR__ . '/../app/Controllers/Api/AuthController.php';
require_once __DIR__ . '/../app/Controllers/Api/TaskApiController.php';
require_once __DIR__ . '/../app/Controllers/Api/ProjectApiController.php';
require_once __DIR__ . '/../app/Controllers/Api/UserApiController.php';

$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$method = $_SERVER['REQUEST_METHOD'];

// Охранник: проверяем токен для всех API, КРОМЕ входа
if (str_starts_with($uri, '/api')) {
    if ($uri !== '/api/auth/login') {
        require_auth();
    }
}

// --- Аутентификация ---
if ($uri === '/api/auth/login' && $method === 'POST') {
    $controller = new App\Controllers\Api\AuthController();
    $controller->login();
}
elseif ($uri === '/api/auth/logout' && $method === 'POST') {
    $controller = new App\Controllers\Api\AuthController();
    $controller->logout();
}
elseif ($uri === '/api/auth/me' && $method === 'GET') {
    $controller = new App\Controllers\Api\AuthController();
    $controller->me();
}
// --- Задачи (Tasks) ---
elseif ($uri === '/api/tasks' && $method === 'GET') {
    $controller = new App\Controllers\Api\TaskApiController();
    $controller->index();
}
elseif ($uri === '/api/tasks' && $method === 'POST') {
    $controller = new App\Controllers\Api\TaskApiController();
    $controller->store();
}
elseif (preg_match('#^/api/tasks/(\d+)$#', $uri, $matches) && $method === 'GET') {
    $controller = new App\Controllers\Api\TaskApiController();
    $controller->show($matches[1]);
}
elseif (preg_match('#^/api/tasks/(\d+)$#', $uri, $matches) && $method === 'PATCH') {
    $controller = new App\Controllers\Api\TaskApiController();
    $controller->update($matches[1]);
}
elseif (preg_match('#^/api/tasks/(\d+)$#', $uri, $matches) && $method === 'DELETE') {
    $controller = new App\Controllers\Api\TaskApiController();
    $controller->destroy($matches[1]);
}
// --- Проекты (Projects) ---
elseif ($uri === '/api/projects' && $method === 'GET') {
    $controller = new App\Controllers\Api\ProjectApiController();
    $controller->index();
}
elseif ($uri === '/api/projects' && $method === 'POST') {
    $controller = new App\Controllers\Api\ProjectApiController();
    $controller->store();
}
elseif (preg_match('#^/api/projects/(\d+)$#', $uri, $matches) && $method === 'GET') {
    $controller = new App\Controllers\Api\ProjectApiController();
    $controller->show($matches[1]);
}
elseif (preg_match('#^/api/projects/(\d+)$#', $uri, $matches) && $method === 'PATCH') {
    $controller = new App\Controllers\Api\ProjectApiController();
    $controller->update($matches[1]);
}
elseif (preg_match('#^/api/projects/(\d+)$#', $uri, $matches) && $method === 'DELETE') {
    $controller = new App\Controllers\Api\ProjectApiController();
    $controller->destroy($matches[1]);
}
// --- Вложенный ресурс: задачи проекта ---
elseif (preg_match('#^/api/projects/(\d+)/tasks$#', $uri, $matches) && $method === 'GET') {
    $controller = new App\Controllers\Api\ProjectApiController();
    $controller->tasks($matches[1]);
}
// --- Пользователи (Users) ---
elseif ($uri === '/api/users' && $method === 'GET') {
    $controller = new App\Controllers\Api\UserApiController();
    $controller->index();
}
elseif ($uri === '/api/users' && $method === 'POST') {
    $controller = new App\Controllers\Api\UserApiController();
    $controller->store();
}
elseif (preg_match('#^/api/users/(\d+)$#', $uri, $matches) && $method === 'GET') {
    $controller = new App\Controllers\Api\UserApiController();
    $controller->show($matches[1]);
}
elseif (preg_match('#^/api/users/(\d+)$#', $uri, $matches) && $method === 'PATCH') {
    $controller = new App\Controllers\Api\UserApiController();
    $controller->update($matches[1]);
}
elseif (preg_match('#^/api/users/(\d+)$#', $uri, $matches) && $method === 'DELETE') {
    $controller = new App\Controllers\Api\UserApiController();
    $controller->destroy($matches[1]);
}
// --- Обработка 405 ---
elseif ($uri === '/api/auth/login' && $method !== 'POST') {
    header('Allow: POST');
    json_error('Метод не разрешён', 405);
}
elseif ($uri === '/api/users' && $method === 'DELETE') {
    header('Allow: GET, POST');
    json_error('Метод не разрешён', 405);
}
// --- Если ничего не подошло ---
else {
    json_error('Страница не найдена', 404);
}