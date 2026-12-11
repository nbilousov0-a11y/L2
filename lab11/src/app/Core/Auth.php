<?php
// app/Core/Auth.php — выдача и проверка токенов входа.

declare(strict_types=1);

namespace App\Core;

use App\Models\UserRepository;

final class Auth
{
    public static function issueToken(int $userId): array
    {
        $token = bin2hex(random_bytes(32));
        $expires = time() + (int) config('token_ttl');

        $pdo = Database::connect(); // <--- connect()
        $pdo->exec('DELETE FROM auth_tokens WHERE expires_at < now()');
        $stmt = $pdo->prepare('INSERT INTO auth_tokens (token_hash, user_id, expires_at) VALUES (:hash, :user_id, to_timestamp(:expires))');
        $stmt->execute(['hash' => hash('sha256', $token), 'user_id' => $userId, 'expires' => $expires]);

        return ['token' => $token, 'expires_at' => date('c', $expires)];
    }

    public static function userByToken(string $token): ?array
    {
        $stmt = Database::connect()->prepare('SELECT user_id FROM auth_tokens WHERE token_hash = :hash AND expires_at > now()'); // <--- connect()
        $stmt->execute(['hash' => hash('sha256', $token)]);
        $userId = $stmt->fetchColumn();
        return $userId === false ? null : (new UserRepository())->find((int) $userId);
    }

    public static function revoke(string $token): void
    {
        $stmt = Database::connect()->prepare('DELETE FROM auth_tokens WHERE token_hash = :hash'); // <--- connect()
        $stmt->execute(['hash' => hash('sha256', $token)]);
    }
}