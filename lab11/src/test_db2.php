<?php
define('BASE_PATH', __DIR__);
require 'app/helpers.php';
require 'app/Core/Database.php';

use App\Core\Database;

try {
    // Исправлено на connection()
    $pdo = Database::connection();
    echo "УСПЕХ! База данных подключена.\n";
} catch (\Throwable $e) {
    echo "ОШИБКА: " . $e->getMessage() . "\n";
}