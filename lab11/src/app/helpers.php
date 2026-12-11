<?php
// app/helpers.php — вспомогательные функции

declare(strict_types=1);

// Загружает конфиг
function config(string $key): mixed
{
    static $config = null;
    if ($config === null) {
        $config = require BASE_PATH . '/config/app.php';
    }
    return $config[$key] ?? null;
}

// Отправляет JSON-ответ
function json_response(mixed $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

// Отправляет JSON-ошибку
function json_error(string $message, int $status = 400, array $errors = []): void
{
    $data = ['error' => $message];
    if ($errors) {
        $data['errors'] = $errors;
    }
    json_response($data, $status);
}

// Проверяет, что запрос к API
function is_api_request(): bool
{
    return str_starts_with($_SERVER['REQUEST_URI'] ?? '', '/api/');
}

// Открытые адреса API (без токена)
function is_public_api(): bool
{
    $uri = $_SERVER['REQUEST_URI'] ?? '';
    return str_starts_with($uri, '/api/auth/login') || str_starts_with($uri, '/api/auth/logout');
}

// Требует авторизацию
function require_auth(): array
{

    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if (!preg_match('/^Bearer\s+(.+)$/i', $header, $m)) {
        json_error('Требуется авторизация', 401);
    }
    $token = $m[1];
    $user = App\Core\Auth::userByToken($token);
    if ($user === null) {
        json_error('Требуется авторизация', 401);
    }
    // Сохраняем пользователя в глобальной переменной для current_user()
    $GLOBALS['current_user'] = $user;
    return $user;
}

// Возвращает текущего пользователя
function current_user(): ?array
{
    return $GLOBALS['current_user'] ?? null;
}

// Оставляет только публичные поля пользователя (без пароля и хеша)
function public_user(array $user): array
{
    return [
        'id' => $user['id'],
        'name' => $user['name'],
        'email' => $user['email'],
        'role' => $user['role'],
    ];
}

// Входные данные JSON
function json_input(): array
{
    $raw = file_get_contents('php://input');

    if ($raw === false || trim($raw) === '') {
        return [];
    }

    $data = json_decode($raw, true);

    if (json_last_error() !== JSON_ERROR_NONE || !is_array($data)) {
        json_error('Некорректный JSON', 400);
    }

    return $data;
}

// Отправляет CORS-заголовки
function send_cors_headers(): void
{
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Cache-Mode, X-Queue-Mode');
}

// Ответ 204 No Content
function no_content(): void
{
    http_response_code(204);
    exit;
}

// Экранирование HTML
function e(string $str): string
{
    return htmlspecialchars($str, ENT_QUOTES, 'UTF-8');
}
function bearer_token(): ?string { return preg_match('/^Bearer\s+(.+)$/i', $_SERVER['HTTP_AUTHORIZATION'] ?? '', $m) ? $m[1] : null; }
function require_role(string $role): array { $user = current_user() ?? require_auth(); if ($user['role'] !== $role) json_error('Доступ запрещён', 403); return $user; }
