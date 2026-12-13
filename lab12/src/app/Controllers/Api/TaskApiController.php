<?php
// app/Controllers/Api/TaskApiController.php — REST API ресурса «Бронирования».

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Events;
use App\Jobs\Jobs;
use App\Models\CachedTaskRepository;
use App\Models\ProjectRepository;
use App\Models\TaskRepository;

final class TaskApiController
{
    private TaskRepository $bookings;
    private ProjectRepository $offers;

    public function __construct()
    {
        $this->bookings = new CachedTaskRepository();
        $this->offers = new ProjectRepository();
    }

    // GET /api/tasks (список бронирований)
    public function index(): void
    {
        $status = is_string($_GET['status'] ?? null) ? $_GET['status'] : '';
        $offerId = is_string($_GET['project_id'] ?? null) && $_GET['project_id'] !== '' ? (int) $_GET['project_id'] : null;
        $q = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
        $sort = is_string($_GET['sort'] ?? null) ? $_GET['sort'] : '';
        $limit = is_string($_GET['limit'] ?? null) && ctype_digit($_GET['limit']) ? min(max((int) $_GET['limit'], 1), 500) : 100;
        $offset = is_string($_GET['offset'] ?? null) && ctype_digit($_GET['offset']) ? (int) $_GET['offset'] : 0;

        $result = $this->bookings->list($status, $offerId, $q, $sort, $limit, $offset);
        header('X-Total-Count: ' . $result['total']);
        json_response($result['rows']);
    }

    // GET /api/tasks/5 (одно бронирование)
    public function show(string $id): void
    {
        $booking = $this->bookings->find((int) $id);
        if ($booking === null) {
            json_error('Бронирование не найдено', 404);
        }
        json_response($booking);
    }

    // POST /api/tasks (создание бронирования)
    public function store(): void
    {
        $data = json_input();
        $data += ['description' => '', 'status' => 'new', 'priority' => 'medium', 'due_date' => null];

        $errors = $this->validate($data);
        if ($errors) {
            json_error('Ошибка проверки данных', 422, $errors);
        }

        $booking = $this->bookings->add($this->clean($data));
        
        // Событие создания бронирования
        Events::log('booking_created', 'Создано бронирование «' . $booking['title'] . '»', [
            'entity_type' => 'booking',
            'entity_id'   => $booking['id'],
            'details'     => ['title' => $booking['title'], 'offer_id' => $booking['project_id']]
        ]);

        header('Location: /api/tasks/' . $booking['id']);
        json_response($booking, 201);
    }

    // PATCH /api/tasks/5 (изменение бронирования)
    public function update(string $id): void
    {
        $booking = $this->bookings->find((int) $id);
        if ($booking === null) {
            json_error('Бронирование не найдено', 404);
        }

        $data = array_merge($booking, json_input());
        $errors = $this->validate($data);
        if ($errors) {
            json_error('Ошибка проверки данных', 422, $errors);
        }

        $updated = $this->bookings->update($booking['id'], $this->clean($data));

        // Событие изменения бронирования
        $changed = [];
        foreach ($updated as $key => $value) {
            if ($key !== 'id' && $booking[$key] !== $value) {
                $changed[] = $key;
            }
        }
        
        if (count($changed) > 0) {
            $desc = 'Изменено бронирование №' . $updated['id'];
            $details = ['changed' => $changed];
            
            if (in_array('status', $changed)) {
                $desc .= ' (статус)';
                $details['status'] = [$booking['status'], $updated['status']];
            }

            Events::log('booking_updated', $desc, [
                'entity_type' => 'booking',
                'entity_id'   => $updated['id'],
                'details'     => $details
            ]);
        }

        json_response($updated);
    }

    // DELETE /api/tasks/5 (удаление бронирования)
    public function destroy(string $id): void
    {
        require_role('manager');
        
        $booking = $this->bookings->find((int) $id); 
        
        if ($booking === null || !$this->bookings->delete((int) $id)) {
            json_error('Бронирование не найдено', 404);
        }

        // Событие удаления бронирования
        Events::log('booking_deleted', 'Удалено бронирование №' . $id . ' «' . $booking['title'] . '»', [
            'entity_type' => 'booking',
            'entity_id'   => (int) $id,
            'details'     => ['title' => $booking['title'], 'offer_id' => $booking['project_id']]
        ]);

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
        if (!is_int($data['project_id'] ?? null) || $this->offers->find($data['project_id']) === null) {
            $errors['project_id'] = 'Предложения с таким номером нет';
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