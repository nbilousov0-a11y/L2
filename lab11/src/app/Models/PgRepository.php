<?php
// app/Models/PgRepository.php — общий родитель всех моделей.
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Cache;
use PDO;

abstract class PgRepository
{
    protected string $table;
    protected string $columns = 'id';

    protected function pdo(): PDO
    {
        // Используем правильный метод connection()
        return Database::connection();
    }

    // Все записи по порядку номеров (с кешированием)
    public function all(): array
    {
        $key = "{$this->table}:all";
        return Cache::remember($key, 300, function () {
            return $this->pdo()->query("SELECT {$this->columns} FROM {$this->table} ORDER BY id")->fetchAll();
        });
    }

    // Запись по номеру или null (с кешированием)
    public function find(int $id): ?array
    {
        $key = "{$this->table}:item:{$id}";
        return Cache::remember($key, 60, function () use ($id) {
            $stmt = $this->pdo()->prepare("SELECT {$this->columns} FROM {$this->table} WHERE id = :id");
            $stmt->execute(['id' => $id]);
            return $stmt->fetch() ?: null;
        });
    }

    // Добавляет запись (с инвалидацией кеша)
    public function add(array $data): array
    {
        $names = array_keys($data);
        $sql = "INSERT INTO {$this->table} (" . implode(', ', $names) . ') VALUES ('
             . implode(', ', array_map(fn(string $n): string => ':' . $n, $names))
             . ") RETURNING {$this->columns}";
        $stmt = $this->pdo()->prepare($sql);
        $stmt->execute($data);
        $result = $stmt->fetch();

        // Инвалидация: удаляем список при добавлении
        $redis = Cache::redis();
        if ($redis) {
            $redis->del("{$this->table}:all");
        }

        return $result;
    }

    // Обновляет запись (с инвалидацией кеша)
    public function update(int $id, array $data): ?array
    {
        $sets = array_map(fn(string $n): string => "$n = :$n", array_keys($data));
        $stmt = $this->pdo()->prepare(
            "UPDATE {$this->table} SET " . implode(', ', $sets) . " WHERE id = :record_id RETURNING {$this->columns}"
        );
        $stmt->execute($data + ['record_id' => $id]);
        $result = $stmt->fetch() ?: null;

        // Инвалидация: удаляем список и карточку
        $redis = Cache::redis();
        if ($redis) {
            $redis->del("{$this->table}:all");
            $redis->del("{$this->table}:item:{$id}");
        }

        return $result;
    }

    // Удаляет запись (с инвалидацией кеша)
    public function delete(int $id): bool
    {
        $stmt = $this->pdo()->prepare("DELETE FROM {$this->table} WHERE id = :id");
        $stmt->execute(['id' => $id]);
        $result = $stmt->rowCount() > 0;

        // Инвалидация: удаляем список и карточку
        $redis = Cache::redis();
        if ($redis) {
            $redis->del("{$this->table}:all");
            $redis->del("{$this->table}:item:{$id}");
        }

        return $result;
    }
}