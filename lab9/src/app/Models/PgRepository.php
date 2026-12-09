<?php
namespace App\Models;

use App\Core\Database;

abstract class PgRepository
{
    protected \PDO $pdo;
    protected string $table;
    protected string $columns = '*';

    public function __construct()
    {
        $this->pdo = Database::connect();
    }

    public function all(): array
    {
        $stmt = $this->pdo->query("SELECT {$this->columns} FROM {$this->table} ORDER BY id");
        return $stmt->fetchAll();
    }

    public function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare("SELECT {$this->columns} FROM {$this->table} WHERE id = :id");
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: null;
    }

    public function add(array $data): array
    {
        $columns = implode(', ', array_keys($data));
        $placeholders = implode(', ', array_map(fn($c) => ":$c", array_keys($data)));
        $sql = "INSERT INTO {$this->table} ($columns) VALUES ($placeholders) RETURNING {$this->columns}";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($data);
        return $stmt->fetch();
    }

    public function update(int $id, array $data): ?array
    {
        $sets = array_map(fn($n) => "$n = :$n", array_keys($data));
        $sql = "UPDATE {$this->table} SET " . implode(', ', $sets) . " WHERE id = :id RETURNING {$this->columns}";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(array_merge($data, ['id' => $id]));
        return $stmt->fetch() ?: null;
    }

    public function delete(int $id): bool
    {
        $stmt = $this->pdo->prepare("DELETE FROM {$this->table} WHERE id = :id");
        $stmt->execute(['id' => $id]);
        return $stmt->rowCount() > 0;
    }
}