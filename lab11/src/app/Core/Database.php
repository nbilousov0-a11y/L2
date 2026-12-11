<?php
// app/Core/Database.php — подключение к PostgreSQL через PDO (лекция 2.2, раздел «Как приложение работает с базой данных»).
// Соединение создаётся один раз за запрос и используется всеми репозиториями.

declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;

final class Database
{
    private static ?PDO $pdo = null;
    public static function connection(): PDO { return self::connect(); }

    public static function connect(): PDO
{
    if (self::$pdo === null) {
        // Жестко задаем порт 5433, так как Docker пробросил базу именно туда
        $dsn = 'pgsql:host=127.0.0.1;port=5435;dbname=taskapp';
        try {
            self::$pdo = new PDO($dsn, 'postgres', 'secret', [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        } catch (PDOException $e) {
            throw new \RuntimeException('База данных недоступна: ' . $e->getMessage(), 503, $e);
        }
    }
    return self::$pdo;
}
}
