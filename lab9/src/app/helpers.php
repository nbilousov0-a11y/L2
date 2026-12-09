<?php
function json_response($data, $status = 200) {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function json_error($message, $status = 400, $errors = []) {
    $data = ['error' => $message];
    if ($errors) {
        $data['errors'] = $errors;
    }
    json_response($data, $status);
}

// Автозагрузка классов
spl_autoload_register(function ($class) {
    $prefix = 'App\\';
    if (strncmp($prefix, $class, strlen($prefix)) !== 0) return;
    $relative = substr($class, strlen($prefix));
    $file = dirname(__DIR__) . '/app/' . str_replace('\\', '/', $relative) . '.php';
    if (file_exists($file)) require $file;
});

function require_auth(): void
{
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if (!preg_match('/^Bearer\s+(.+)$/i', $header, $m)) {
        json_error('Требуется авторизация', 401);
    }
    $token = $m[1];
    
    // Ищем по хешу (используем полный путь к классу)
    $stmt = \App\Core\Database::connect()->prepare('SELECT user_id FROM auth_tokens WHERE token_hash = :hash AND expires_at > now()');
    $stmt->execute(['hash' => hash('sha256', $token)]);
    $userId = $stmt->fetchColumn();
    
    if ($userId === false) {
        json_error('Требуется авторизация', 401);
    }
    
    // Загружаем пользователя
    $userStmt = \App\Core\Database::connect()->prepare('SELECT * FROM users WHERE id = :id');
    $userStmt->execute(['id' => $userId]);
    $user = $userStmt->fetch();
    
    if (!$user) {
        json_error('Требуется авторизация', 401);
    }
    
    $GLOBALS['current_user'] = $user;
}

function current_user(): ?array
{
    return $GLOBALS['current_user'] ?? null;
}

function public_user(array $user): array
{
    return [
        'id' => $user['id'],
        'name' => $user['name'],
        'email' => $user['email'],
        'role' => $user['role'],
    ];
}

function json_input(): array
{
    $raw = file_get_contents('php://input');
    return json_decode($raw, true) ?? [];
}

function require_role(string $role): void
{
    $user = current_user();
    if ($user === null || $user['role'] !== $role) {
        json_error('Доступ запрещён', 403);
    }
}

function no_content(): void
{
    http_response_code(204);
    exit;
}