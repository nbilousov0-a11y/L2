<?php
declare(strict_types=1);

namespace App\Jobs;

use App\Core\Database;
use PDO;

class NotificationJob
{
    public static function handle(array $payload, string $jobId, int $attempt): void
    {
        Jobs::pause(config('queue')['notify_seconds']);
        $pdo = Database::connect();
        
        // Находим всех руководителей
        $stmt = $pdo->query("SELECT id FROM users WHERE role = 'manager'");
        $managers = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($managers as $manager) {
            // Не отправляем уведомление тому, кто сам изменил задачу
            if ($manager['id'] == $payload['actor_id']) {
                continue;
            }
            
            // Идемпотентность: INSERT ... ON CONFLICT DO NOTHING
            $stmt = $pdo->prepare("
                INSERT INTO notifications (job_id, user_id, task_id, message, created_at) 
                VALUES (:job_id, :user_id, :task_id, :message, NOW()) 
                ON CONFLICT (job_id, user_id) DO NOTHING
            ");
            
            $message = "Пользователь {$payload['actor_name']} изменил статус задачи «{$payload['title']}» с {$payload['old_status']} на {$payload['new_status']}";
            
            $stmt->execute([
                'job_id' => $jobId,
                'user_id' => $manager['id'],
                'task_id' => $payload['task_id'],
                'message' => $message
            ]);
        }
    }
}