<?php
// app/Models/EventRepository.php — поиск по журналу событий для API.

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

class EventRepository
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::connection();
    }

    // TODO 3.1: Список событий с сортировкой, пагинацией и общим числом
    public function search(array $params = []): array
    {
        $where = $this->buildWhere($params);
        
        // Сортировка (по умолчанию новые сверху)
        $sort = $params['sort'] ?? '-time';
        $orderBy = ($sort === 'time') ? 'e.occurred_at ASC' : 'e.occurred_at DESC';
        
        // Пагинация
        $limit = min((int) ($params['limit'] ?? 50), 500);
        $offset = max((int) ($params['offset'] ?? 0), 0);

        // Считаем общее количество для заголовка X-Total-Count
        $countSql = "SELECT COUNT(*) FROM events e $where";
        $countStmt = $this->pdo->prepare($countSql);
        $this->bindWhere($countStmt, $params);
        $countStmt->execute();
        $total = (int) $countStmt->fetchColumn();

        // Получаем сами события с LEFT JOIN на пользователей (чтобы узнать имя)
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

    // TODO 3.2: Построение WHERE-условия для фильтров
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
            // Обе границы включительно
            $where[] = "e.occurred_at >= CAST(:from AS date)";
        }
        if (!empty($params['to'])) {
            $where[] = "e.occurred_at < CAST(:to AS date) + interval '1 day'";
        }

        return count($where) > 0 ? 'WHERE ' . implode(' AND ', $where) : '';
    }

    // Привязка параметров для WHERE (чтобы избежать SQL-инъекций)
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