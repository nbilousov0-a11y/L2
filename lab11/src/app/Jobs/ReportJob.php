<?php
declare(strict_types=1);

namespace App\Jobs;

use App\Core\Database;
use PDO;

class ReportJob
{
    public static function handle(array $payload, string $jobId, int $attempt): void
    {
        // Исправлено на connection()
        $pdo = Database::connection();
        
        $stmt = $pdo->prepare("UPDATE report_requests SET status = 'processing' WHERE id = :id");
        $stmt->execute(['id' => $payload['report_id']]);
        
        try {
            $stmt = $pdo->query("SELECT id, title, status, priority, due_date FROM tasks ORDER BY id");
            $tasks = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            $storageDir = __DIR__ . '/../../storage/reports';
            if (!is_dir($storageDir)) {
                mkdir($storageDir, 0777, true);
            }

            $filename = "report-{$payload['report_id']}.csv";
            $filepath = $storageDir . '/' . $filename;
            
            $file = fopen($filepath, 'w');
            fwrite($file, "\xEF\xBB\xBF"); 
            
            fputcsv($file, ['ID', 'Название', 'Статус', 'Приоритет', 'Срок'], ';');
            
            foreach ($tasks as $task) {
                fputcsv($file, $task, ';');
            }
            fclose($file);
            
            $stmt = $pdo->prepare("UPDATE report_requests SET status = 'done', rows_count = :count, file_path = :path WHERE id = :id");
            $stmt->execute([
                'count' => count($tasks),
                'path'  => $filename,
                'id'    => $payload['report_id']
            ]);
            
        } catch (\Throwable $e) {
            $stmt = $pdo->prepare("UPDATE report_requests SET status = 'failed', error = :error WHERE id = :id");
            $stmt->execute([
                'error' => $e->getMessage(),
                'id'    => $payload['report_id']
            ]);
            throw $e;
        }
    }
}