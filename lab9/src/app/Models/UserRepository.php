<?php
// app/Models/UserRepository.php — модель участников команды (таблица users).

declare(strict_types=1);

namespace App\Models;

final class UserRepository extends PgRepository
{
    protected string $table = 'users';
    protected string $columns = 'id, name, email, role, password_hash';

    public function findByEmail(string $email): ?array
    {
        $stmt = $this->pdo->prepare("SELECT {$this->columns} FROM users WHERE lower(email) = lower(:email)");
        $stmt->execute(['email' => $email]);
        return $stmt->fetch() ?: null;
    }
}