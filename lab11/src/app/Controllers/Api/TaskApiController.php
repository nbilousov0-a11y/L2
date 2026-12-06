<?php
// app/Controllers/Api/TaskApiController.php — REST API ресурса «задачи» (/api/tasks).

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Queue;
use App\Jobs\Jobs;
use App\Models\CachedTaskRepository;
use App\Models\ProjectRepository;
use App\Models\TaskRepository;

final class TaskApiController
{
    private TaskRepository $tasks;
    private ProjectRepository $projects;

    public function __construct()
    {
        $this->tasks = new CachedTaskRepository();
        $this->projects = new ProjectRepository();
    }

    // GET /api/tasks
    public function index(): void
    {
        $status = is_string($_GET['status'] ?? null) ? $_GET['status'] : '';
        $projectId = is_string($_GET['project_id'] ?? null) && $_GET['project_id'] !== '' ? (int) $_GET['project_id'] : null;
        $q = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
        $sort = is_string($_GET['sort'] ?? null) ? $_GET['sort'] : '';
        $limit = is_string($_GET['limit'] ?? null) && ctype_digit($_GET['limit']) ? min(max((int) $_GET['limit'], 1), 500) : 100;
        $offset = is_string($_GET['offset'] ?? null) && ctype_digit($_GET['offset']) ? (int) $_GET['offset'] : 0;

        $result = $this->tasks->list($status, $projectId, $q, $sort, $limit, $offset);
        header('X-Total-Count: ' . $result['total']);
        json_response($result['rows']);
    }

    // GET /api/tasks/5
    public function show(string $id): void
    {
        $task = $this->tasks->find((int) $id);
        if ($task === null) {
            json_error('Задача не найдена', 404);
        }
        json_response($task);
    }

    // POST /api/tasks
    public function store(): void
    {
        $data = json_input();
        $data += ['description' => '', 'status' => 'new', 'priority' => 'medium', 'due_date' => null];

        $errors = $this->validate($data);
        if ($errors) {
            json_error('Ошибка проверки данных', 422, $errors);
        }

        $task = $this->tasks->add($this->clean($data));

        // TODO 3.4: Ставим в очередь на индексацию в OpenSearch
        Queue::push('search_index', ['task_id' => (int) $task['id']]);

        header('Location: /api/tasks/' . $task['id']);
        json_response($task, 201);
    }

    // PUT или PATCH /api/tasks/5
    public function update(string $id): void
    {
        $task = $this->tasks->find((int) $id);
        if ($task === null) {
            json_error('Задача не найдена', 404);
        }

        $data = array_merge($task, json_input());
        $errors = $this->validate($data);
        if ($errors) {
            json_error('Ошибка проверки данных', 422, $errors);
        }

        $updated = $this->tasks->update($task['id'], $this->clean($data));

        // Постановка в очередь при смене статуса (уведомление)
        if ($updated['status'] !== $task['status']) {
            $actor = current_user();
            $jobId = Jobs::dispatch('notification', [
                'task_id'    => $updated['id'],
                'title'      => $updated['title'],
                'old_status' => $task['status'],
                'new_status' => $updated['status'],
                'actor_id'   => $actor['id'],
                'actor_name' => $actor['name'],
            ]);
            if ($jobId !== null) {
                header('X-Job-Id: ' . $jobId);
            }
        }

        // TODO 3.4: Ставим в очередь на индексацию в OpenSearch (при любом изменении)
        Queue::push('search_index', ['task_id' => (int) $updated['id']]);

        json_response($updated);
    }

    // DELETE /api/tasks/5 — только руководитель (manager)
    public function destroy(string $id): void
    {
        require_role('manager');
        if (!$this->tasks->delete((int) $id)) {
            json_error('Задача не найдена', 404);
        }

        // TODO 3.4: Ставим в очередь на удаление из OpenSearch
        Queue::push('search_index', ['task_id' => (int) $id]);

        no_content();
    }

    private function clean(array $data): array
    {
        return [
            'project_id'  => (int) $data['project_id'],
            'title'       => trim($data['title']),
            'description' => trim((string) ($data['description'] ?? '')),
            'status'      => $data['status'],
            'priority'    => $data['priority'],
            'due_date'    => $data['due_date'],
        ];
    }

    private function validate(array $data): array
    {
        $errors = [];
        if (!is_string($data['title'] ?? null) || mb_strlen(trim($data['title'])) < 3) {
            $errors['title'] = 'Название — не короче 3 символов';
        }
        if (isset($data['description']) && (!is_string($data['description']) || mb_strlen($data['description']) > 1000)) {
            $errors['description'] = 'Описание — строка не длиннее 1000 символов';
        }
        if (!is_int($data['project_id'] ?? null) || $this->projects->find($data['project_id']) === null) {
            $errors['project_id'] = 'Проекта с таким номером нет';
        }
        if (!in_array($data['status'] ?? null, ['new', 'in_progress', 'done'], true)) {
            $errors['status'] = 'Статус: new, in_progress или done';
        }
        if (!in_array($data['priority'] ?? null, ['low', 'medium', 'high'], true)) {
            $errors['priority'] = 'Приоритет: low, medium или high';
        }
        $due = $data['due_date'] ?? null;
        if ($due !== null && (!is_string($due) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $due))) {
            $errors['due_date'] = 'Дата в формате ГГГГ-ММ-ДД или null';
        }
        return $errors;
    }
}