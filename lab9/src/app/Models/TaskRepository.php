<?php
// app/Models/TaskRepository.php — модель задач (таблица tasks).

declare(strict_types=1);

namespace App\Models;

final class TaskRepository extends PgRepository
{
    protected string $table = 'tasks';
    protected string $columns = 'id, project_id, title, description, status, priority, due_date';

    // Задачи одного проекта
    public function byProject(int $projectId): array
    {
        $stmt = $this->pdo->prepare("SELECT {$this->columns} FROM tasks WHERE project_id = :project_id ORDER BY id");
        $stmt->execute(['project_id' => $projectId]);
        return $stmt->fetchAll();
    }

    // Список задач с фильтрами
    public function search(string $status, ?int $projectId, string $q, string $sort): array
    {
        $sql = "SELECT {$this->columns} FROM tasks WHERE 1 = 1";
        $params = [];

        if ($status !== '') {
            $sql .= ' AND status = :status';
            $params['status'] = $status;
        }
        if ($projectId !== null) {
            $sql .= ' AND project_id = :project_id';
            $params['project_id'] = $projectId;
        }
        if ($q !== '') {
            $sql .= ' AND title ILIKE :q';
            $params['q'] = '%' . str_replace(['%', '_'], ['\%', '\_'], $q) . '%';
        }

        $field = ltrim($sort, '-');
        if (!in_array($field, ['id', 'title', 'due_date'], true)) {
            $field = 'id';
        }
        $sql .= " ORDER BY $field " . (str_starts_with($sort, '-') ? 'DESC' : 'ASC') . ', id';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
}