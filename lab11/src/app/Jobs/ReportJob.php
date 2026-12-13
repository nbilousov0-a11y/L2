<?php
declare(strict_types=1);

namespace App\Jobs;

use App\Core\Database;
use PDO;

class ReportJob
{
    public static function handle(array $payload, string $jobId, int $attempt): void
    {
        $pdo = Database::connection();
        
        // Статус processing
        $stmt = $pdo->prepare("UPDATE report_requests SET status = 'processing', error = NULL WHERE id = :id");
        $stmt->execute(['id' => $payload['report_id']]);
        
        try {
            Jobs::pause(config('queue')['report_seconds']);
            // Получаем все задачи
            $stmt = $pdo->query("SELECT t.id, p.title AS project, t.title, t.status, t.priority, t.due_date FROM tasks t JOIN projects p ON p.id=t.project_id ORDER BY t.id");
            $tasks = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Создаем папку, если нет
            $storageDir = __DIR__ . '/../../storage/reports';
            if (!is_dir($storageDir)) {
                mkdir($storageDir, 0777, true);
            }

            // Создаем CSV
            $filename = "report-{$payload['report_id']}.csv";
            $filepath = $storageDir . '/' . $filename;
            
            $file = fopen($filepath, 'w');
            if ($file === false) throw new \RuntimeException('Не удалось открыть CSV');
            fwrite($file, "\xEF\xBB\xBF"); // BOM для Excel
            fputcsv($file, ['id', 'project', 'title', 'status', 'priority', 'due_date'], ';');
            
            foreach ($tasks as $task) {
                fputcsv($file, $task, ';');
            }
            fclose($file);
            
            // Статус done и сохраняем file_path
            $stmt = $pdo->prepare("UPDATE report_requests SET status = 'done', rows_count = :count, file_name = :path, finished_at = NOW(), error = NULL WHERE id = :id");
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