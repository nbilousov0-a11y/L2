<?php
namespace App\Controllers\Api;

use App\Core\Database;

final class AuthController
{
    public function login(): void
    {
        $raw = file_get_contents('php://input');
        
        // Если тело не пустое и не является валидным JSON — возвращаем 400
        if ($raw !== '' && json_decode($raw) === null) {
            json_error('Тело запроса должно быть корректным JSON-объектом', 400);
        }
        
        $data = json_decode($raw, true) ?? [];
        $email = trim((string)($data['email'] ?? ''));
        $password = (string)($data['password'] ?? '');

        if ($email === '' || $password === '') {
            json_error('Ошибка проверки данных', 422, [
                'email' => 'обязательное поле',
                'password' => 'обязательное поле'
            ]);
        }

        $pdo = Database::connect();
        $stmt = $pdo->prepare('SELECT * FROM users WHERE lower(email) = lower(:email)');
        $stmt->execute(['email' => $email]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            json_error('Неверный email или пароль', 401);
        }

        // Создаем токен и сохраняем ХЕШ
        $token = bin2hex(random_bytes(32));
        $expires = time() + 7200;
        
        $pdo->exec('DELETE FROM auth_tokens WHERE expires_at < now()');
        
        $stmt = $pdo->prepare('INSERT INTO auth_tokens (token_hash, user_id, expires_at) VALUES (:hash, :user_id, to_timestamp(:expires))');
        $stmt->execute([
            'hash' => hash('sha256', $token),
            'user_id' => $user['id'],
            'expires' => $expires
        ]);

        json_response([
            'token' => $token,
            'expires_at' => date('c', $expires),
            'user' => public_user($user)
        ]);
    }

    public function logout(): void
    {
        $header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
        if (preg_match('/^Bearer\s+(.+)$/i', $header, $m)) {
            $token = $m[1];
            $stmt = Database::connect()->prepare('DELETE FROM auth_tokens WHERE token_hash = :hash');
            $stmt->execute(['hash' => hash('sha256', $token)]);
        }
        no_content();
    }

    public function me(): void
    {
        $user = current_user();
        if ($user === null) {
            json_error('Требуется авторизация', 401);
        }
        json_response(public_user($user));
    }
}