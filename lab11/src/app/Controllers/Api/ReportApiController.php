<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Database;
use App\Jobs\Jobs;
use PDO;

class ReportApiController
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::connection();
    }

    // POST /api/reports
    public function create(): void
    {
        $user = current_user();
        if (!$user) {
            json_error('Не авторизован', 401);
        }

        // Создаем заявку
        $stmt = $this->pdo->prepare("
            INSERT INTO report_requests (user_id, status, created_at) 
            VALUES (:user_id, 'queued', NOW()) 
            RETURNING id
        ");
        $stmt->execute(['user_id' => $user['id']]);
        $reportId = $stmt->fetchColumn();

        // Ставим задачу в очередь
        if (Jobs::dispatch('report', ['report_id' => (int) $reportId]) === null) {
            (new \App\Models\ReportRequestRepository())->markFailed((int) $reportId, 'Очередь недоступна');
            json_error('Очередь недоступна', 503);
        }

        // Отвечаем 202
        header('Location: /api/reports/' . $reportId);
        json_response([
            'id' => $reportId,
            'status' => 'queued'
        ], 202);
    }

    // GET /api/reports/{id}
    public function show(string $id): void
    {
        $user = current_user();
        
        $stmt = $this->pdo->prepare("SELECT * FROM report_requests WHERE id = :id");
        $stmt->execute(['id' => $id]);
        $report = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$report) {
            json_error('Отчет не найден', 404);
        }

        if ($report['user_id'] != $user['id'] && $user['role'] !== 'manager') {
            json_error('Доступ запрещен', 403);
        }

        json_response([
            'id' => $report['id'],
            'status' => $report['status'],
            'rows_count' => $report['rows_count'],
            'error' => $report['error']
        ]);
    }
    public function summary(): void
    {
        require_role('manager');
        json_response(\App\Core\Cache::remember('report:summary', 60, fn() => (new \App\Models\ReportRepository())->summary()));
    }
    public function download(string $id): void
    {
        $user = current_user() ?? require_auth();
        $report = (new \App\Models\ReportRequestRepository())->find((int) $id);
        if (!$report) json_error('Отчет не найден', 404);
        if ($report['user_id'] != $user['id'] && $user['role'] !== 'manager') json_error('Доступ запрещен', 403);
        if ($report['status'] !== 'done') json_error('Отчет не готов', 409);
        $path = BASE_PATH . '/storage/reports/' . basename($report['file_name']);
        if (!is_file($path)) json_error('Файл не найден', 404);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . basename($path) . '"');
        readfile($path);
    }
}
