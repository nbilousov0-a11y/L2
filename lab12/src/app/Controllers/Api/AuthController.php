<?php
// app/Controllers/Api/AuthController.php — вход, выход, проверка сессии.

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Auth;
use App\Core\Events;
use App\Core\Database;

final class AuthController
{
    // POST /api/auth/login
    public function login(): void
    {
        $data = json_input();
        $email = trim((string) ($data['email'] ?? ''));
        $password = (string) ($data['password'] ?? '');

        if ($email === '' || $password === '') {
            json_error('Укажите email и пароль', 422, ['email' => 'обязательное поле', 'password' => 'обязательное поле']);
        }

        $pdo = Database::connection();
        $stmt = $pdo->prepare('SELECT * FROM users WHERE lower(email) = lower(:email)');
        $stmt->execute(['email' => $email]);
        $user = $stmt->fetch();

        if (!$user) {
            Events::log('login_failed', 'Неудачная попытка входа: ' . $email, [
                'details' => ['email' => $email, 'reason' => 'unknown_email']
            ]);
            json_error('Неверный email или пароль', 401);
        }

        if (!password_verify($password, $user['password_hash'])) {
            Events::log('login_failed', 'Неудачная попытка входа: ' . $email, [
                'details' => ['email' => $email, 'reason' => 'wrong_password']
            ]);
            json_error('Неверный email или пароль', 401);
        }

        $tokenData = Auth::issueToken((int) $user['id']);

        Events::log('login', 'Вход в систему: ' . $user['name'], [
            'user_id' => $user['id'],
            'entity_type' => 'user',
            'entity_id' => $user['id'],
            'details' => ['role' => $user['role'], 'email' => $user['email']]
        ]);

        json_response([
            'token' => $tokenData['token'],
            'expires_at' => $tokenData['expires_at'],
            'user' => public_user($user)
        ]);
    }

    // POST /api/auth/logout
    public function logout(): void
    {
        $user = current_user();
        $header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
        
        if (preg_match('/^Bearer\s+(.+)$/i', $header, $m)) {
            $token = $m[1];
            
            if ($user) {
                Events::log('logout', 'Выход из системы: ' . $user['name'], [
                    'entity_type' => 'user',
                    'entity_id' => $user['id']
                ]);
            }
            
            Auth::revoke($token);
        }
        
        no_content();
    }

    // GET /api/auth/me
    public function me(): void
    {
        $user = current_user();
        if ($user === null) {
            json_error('Требуется авторизация', 401);
        }
        json_response(public_user($user));
    }
}