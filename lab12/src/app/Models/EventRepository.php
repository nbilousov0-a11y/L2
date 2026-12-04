<?php
// app/Models/EventRepository.php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;
use PDOStatement;

class EventRepository
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::connection();
    }

    // TODO 3.1 + 3.2: Поиск с фильтрами, сортировкой и пагинацией
    public function search(array $params, string $sort = '-time', int $limit = 50, int $offset = 0): array
    {
        $where = $this->buildWhere($params);
        
        // Сортировка (по умолчанию новые сверху)
        $orderBy = ($sort === 'time') ? 'e.occurred_at ASC' : 'e.occurred_at DESC';
        
        // Защита от слишком больших значений
        $limit = min(max($limit, 1), 500);
        $offset = max($offset, 0);

        // 1. Считаем общее количество для заголовка X-Total-Count
        $countSql = "SELECT COUNT(*) FROM events e $where";
        $countStmt = $this->pdo->prepare($countSql);
        $this->bindWhere($countStmt, $params);
        $countStmt->execute();
        $total = (int) $countStmt->fetchColumn();

        // 2. Получаем сами события с LEFT JOIN на пользователей
        $sql = "
            SELECT e.*, u.name AS user_name 
            FROM events e
            LEFT JOIN users u ON u.id = e.user_id
            $where
            ORDER BY $orderBy
            LIMIT :limit OFFSET :offset
        ";
        
        $stmt = $this->pdo->prepare($sql);
        $this->bindWhere($stmt, $params);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        
        $rows = $stmt->fetchAll();

        // Декодируем JSON-поле details в массив для удобства клиента
        foreach ($rows as &$row) {
            if (is_string($row['details'])) {
                $row['details'] = json_decode($row['details'], true) ?? [];
            }
        }

        return [
            'total' => $total,
            'rows'  => $rows
        ];
    }

    // Построение WHERE-условия для фильтров
    private function buildWhere(array $params): string
    {
        $where = [];
        
        if (!empty($params['type'])) {
            $where[] = "e.type = :type";
        }
        if (!empty($params['user_id'])) {
            $where[] = "e.user_id = :user_id";
        }
        if (!empty($params['from'])) {
            $where[] = "e.occurred_at >= CAST(:from AS date)";
        }
        if (!empty($params['to'])) {
            $where[] = "e.occurred_at < CAST(:to AS date) + interval '1 day'";
        }

        return count($where) > 0 ? 'WHERE ' . implode(' AND ', $where) : '';
    }

    // Привязка параметров для WHERE (защита от SQL-инъекций)
    private function bindWhere(PDOStatement $stmt, array $params): void
    {
        if (!empty($params['type'])) {
            $stmt->bindValue(':type', $params['type']);
        }
        if (!empty($params['user_id'])) {
            $stmt->bindValue(':user_id', (int)$params['user_id'], PDO::PARAM_INT);
        }
        if (!empty($params['from'])) {
            $stmt->bindValue(':from', $params['from']);
        }
        if (!empty($params['to'])) {
            $stmt->bindValue(':to', $params['to']);
        }
    }
}