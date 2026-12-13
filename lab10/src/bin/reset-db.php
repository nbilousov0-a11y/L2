<?php
declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
require __DIR__ . '/../app/helpers.php';
require __DIR__ . '/../app/Core/Database.php';
require __DIR__ . '/../app/Core/Cache.php';
require __DIR__ . '/../app/Core/Queue.php';

use App\Core\Database;
use App\Core\Cache;
use App\Core\Queue;

echo "Сброс базы данных...\n";

// Подключаемся к базе
$pdo = Database::connection(); // Исправлено на connection()

// Выполняем SQL-файлы
$pdo->exec(file_get_contents(__DIR__ . '/../sql/schema.sql'));
echo "выполнен sql/schema.sql\n";

$pdo->exec(file_get_contents(__DIR__ . '/../sql/seed.sql'));
echo "выполнен sql/seed.sql\n";

// Очищаем кеш и очередь
try {
    Cache::flushApp();
    echo "кеш очищен\n";
} catch (\Throwable $e) {
    echo "ошибка очистки кеша: " . $e->getMessage() . "\n";
}

try {
    Queue::flush();
    echo "очередь задач очищена\n";
} catch (\Throwable $e) {
    echo "ошибка очистки очереди: " . $e->getMessage() . "\n";
}

echo "Готово.\n";