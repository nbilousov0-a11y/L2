<?php
define('BASE_PATH', __DIR__); 
require 'app/helpers.php';
require 'app/Core/Database.php';
require 'app/Core/Cache.php';
require 'app/Core/Queue.php';
require 'app/Jobs/Jobs.php';

use App\Core\Database;
use App\Jobs\Jobs;

// Исправлено на connection()
$pdo = Database::connection();

$stmt = $pdo->query("INSERT INTO report_requests (user_id, status, created_at) VALUES (1, 'queued', NOW()) RETURNING id");
$id = $stmt->fetchColumn();

echo "Создана заявка на отчет с ID: {$id}\n";

Jobs::dispatch('report', ['report_id' => $id]);

echo "Задача поставлена в очередь.\n";