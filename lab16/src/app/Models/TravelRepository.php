<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class TravelRepository
{
    private function query(string $sql, array $params = []): \PDOStatement
    {
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    public function offers(): array
    {
        return $this->query('SELECT * FROM offers ORDER BY id')->fetchAll();
    }

    public function offer(int $id): ?array
    {
        return $this->query('SELECT * FROM offers WHERE id = ?', [$id])->fetch() ?: null;
    }

    public function saveOffer(array $data, ?int $id = null): ?array
    {
        $params = [$data['title'], $data['destination'], $data['description'], $data['start_date'], $data['end_date'], $data['price']];
        if ($id === null) {
            return $this->query('INSERT INTO offers (title,destination,description,start_date,end_date,price) VALUES (?,?,?,?,?,?) RETURNING *', $params)->fetch();
        }
        $params[] = $id;
        return $this->query('UPDATE offers SET title=?,destination=?,description=?,start_date=?,end_date=?,price=? WHERE id=? RETURNING *', $params)->fetch() ?: null;
    }

    public function bookings(?int $userId, int $limit = 100, int $offset = 0): array
    {
        $sql = 'SELECT b.*, o.title, o.destination, o.start_date, o.end_date, o.price, u.name AS client_name
                FROM bookings b JOIN offers o ON o.id=b.offer_id JOIN users u ON u.id=b.user_id';
        $sql .= ($userId === null ? '' : ' WHERE b.user_id=?') . ' ORDER BY b.id DESC';
        $params = $userId === null ? [] : [$userId];
        if (getenv('LAB16_BASELINE') !== '1') {
            $sql .= ' LIMIT ? OFFSET ?';
            $params[] = $limit;
            $params[] = $offset;
        }
        return $this->query($sql, $params)->fetchAll();
    }

    public function countBookings(?int $userId): int
    {
        return (int)$this->query('SELECT COUNT(*) FROM bookings' . ($userId === null ? '' : ' WHERE user_id=?'), $userId === null ? [] : [$userId])->fetchColumn();
    }

    public function booking(int $id): ?array
    {
        return $this->query('SELECT b.*, o.title, o.destination, o.start_date, o.end_date, o.price
            FROM bookings b JOIN offers o ON o.id=b.offer_id WHERE b.id=?', [$id])->fetch() ?: null;
    }

    public function createBooking(int $userId, int $offerId, int $people, string $note): array
    {
        return $this->query('INSERT INTO bookings(user_id,offer_id,people,note) VALUES (?,?,?,?) RETURNING *',
            [$userId, $offerId, $people, $note])->fetch();
    }

    public function changeStatus(int $id, string $status): ?array
    {
        return $this->query("UPDATE bookings SET status=? WHERE id=? AND status='pending' RETURNING *", [$status, $id])->fetch() ?: null;
    }

    public function counts(int $offerId): array
    {
        return $this->query("SELECT COUNT(*) AS total,
            COUNT(*) FILTER (WHERE status='pending') AS pending,
            COUNT(*) FILTER (WHERE status='confirmed') AS confirmed,
            COUNT(*) FILTER (WHERE status='cancelled') AS cancelled
            FROM bookings WHERE offer_id=?", [$offerId])->fetch();
    }
}
