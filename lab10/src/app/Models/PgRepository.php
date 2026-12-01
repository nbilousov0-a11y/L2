<?php

namespace App\Models;

use App\Core\Database;
use App\Core\Cache;

abstract class PgRepository
{
    protected \PDO $pdo;
    protected string $table;

    public function __construct()
    {
        $this->pdo = Database::connect();
    }

    public function all(): array
    {
        // Кешируем список на 5 минут (300 секунд).
        $key = "{$this->table}:all";
        
        return Cache::remember($key, 300, function () {
            $stmt = $this->pdo->query("SELECT * FROM {$this->table} ORDER BY id");
            return $stmt->fetchAll();
        });
    }

    public function find(int $id): ?array
    {
        // Кешируем одну запись на 1 минуту (60 секунд).
        $key = "{$this->table}:item:{$id}";
        
        return Cache::remember($key, 60, function () use ($id) {
            $stmt = $this->pdo->prepare("SELECT * FROM {$this->table} WHERE id = :id");
            $stmt->execute(['id' => $id]);
            return $stmt->fetch() ?: null;
        });
    }

    public function add(array $data): array
    {
        $columns = implode(', ', array_keys($data));
        $placeholders = implode(', ', array_map(fn($c) => ":$c", array_keys($data)));
        $sql = "INSERT INTO {$this->table} ($columns) VALUES ($placeholders) RETURNING *";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($data);
        $result = $stmt->fetch();

        // ИНВАЛИДАЦИЯ: После добавления очищаем список, чтобы он обновился
        $redis = Cache::redis();
        if ($redis) {
            $redis->del("{$this->table}:all");
        }

        return $result;
    }

    // Метод для обновления (PATCH/PUT), если он есть в твоем приложении
    public function update(int $id, array $data): array
    {
        $setParts = [];
        foreach (array_keys($data) as $column) {
            $setParts[] = "$column = :$column";
        }
        $setString = implode(', ', $setParts);
        
        $sql = "UPDATE {$this->table} SET $setString WHERE id = :id RETURNING *";
        $stmt = $this->pdo->prepare($sql);
        $data['id'] = $id; // добавляем id в массив для execute
        $stmt->execute($data);
        $result = $stmt->fetch();

        // ИНВАЛИДАЦИЯ: Очищаем и список, и карточку конкретной записи
        $redis = Cache::redis();
        if ($redis) {
            $redis->del("{$this->table}:all");
            $redis->del("{$this->table}:item:{$id}");
        }

        return $result;
    }

    // Метод для удаления (DELETE), если он есть в твоем приложении
    public function delete(int $id): bool
    {
        $stmt = $this->pdo->prepare("DELETE FROM {$this->table} WHERE id = :id");
        $result = $stmt->execute(['id' => $id]);

        // ИНВАЛИДАЦИЯ: Очищаем и список, и карточку конкретной записи
        $redis = Cache::redis();
        if ($redis) {
            $redis->del("{$this->table}:all");
            $redis->del("{$this->table}:item:{$id}");
        }

        return $result;
    }
}