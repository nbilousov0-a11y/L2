<?php
declare(strict_types=1);
define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');
require APP_PATH . '/autoload.php';
require APP_PATH . '/helpers.php';
$pdo=App\Core\Database::connection();
$pdo->beginTransaction();
try {
    $pdo->exec("DELETE FROM bookings WHERE note='synthetic-profile'");
    $pdo->exec("INSERT INTO bookings(user_id,offer_id,people,note,status)
        SELECT 2+(i%2), 1+(i%4), 1+(i%4), 'synthetic-profile',
        (ARRAY['pending','confirmed','cancelled'])[1+(i%3)]
        FROM generate_series(1,50000) AS i");
    $pdo->commit();
} catch (Throwable $e) { $pdo->rollBack(); throw $e; }
$pdo->exec('ANALYZE bookings');
echo 'Синтетических заявок: ' . $pdo->query("SELECT count(*) FROM bookings WHERE note='synthetic-profile'")->fetchColumn() . PHP_EOL;
