<?php
// app/Controllers/Api/ProjectApiController.php — REST API ресурса «Туристические предложения».

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Events;
use App\Core\Queue;
use App\Models\CachedProjectRepository;
use App\Models\ProjectRepository;

final class ProjectApiController
{
    private ProjectRepository $offers;

    public function __construct()
    {
        $this->offers = new CachedProjectRepository();
    }

    // GET /api/projects
    public function index(): void
    {
        json_response($this->offers->all());
    }

    // GET /api/projects/5
    public function show(string $id): void
    {
        $offer = $this->offers->find((int) $id);
        if ($offer === null) {
            json_error('Предложение не найдено', 404);
        }
        json_response($offer);
    }

    // POST /api/projects
    public function store(): void
    {
        require_role('manager');
        $data = json_input();
        
        if (!is_string($data['title'] ?? null) || mb_strlen(trim($data['title'])) < 3) {
            json_error('Название — не короче 3 символов', 422, ['title' => 'Название — не короче 3 символов']);
        }

        $offer = $this->offers->add(['title' => trim($data['title'])]);

        // Событие создания предложения
        Events::log('offer_created', 'Создано предложение «' . $offer['title'] . '»', [
            'entity_type' => 'offer',
            'entity_id'   => $offer['id'],
            'details'     => ['title' => $offer['title']]
        ]);

        header('Location: /api/projects/' . $offer['id']);
        json_response($offer, 201);
    }

    // PATCH /api/projects/5
    public function update(string $id): void
    {
        require_role('manager');
        $offer = $this->offers->find((int) $id);
        if ($offer === null) {
            json_error('Предложение не найдено', 404);
        }

        $data = json_input();
        if (!is_string($data['title'] ?? null) || mb_strlen(trim($data['title'])) < 3) {
            json_error('Название — не короче 3 символов', 422, ['title' => 'Название — не короче 3 символов']);
        }

        $updated = $this->offers->update((int) $id, ['title' => trim($data['title'])]);

        // Событие изменения предложения
        Events::log('offer_updated', 'Изменено предложение №' . $id . ' «' . $updated['title'] . '»', [
            'entity_type' => 'offer',
            'entity_id'   => (int) $id,
            'details'     => ['title' => $updated['title']]
        ]);

        // TODO 3.4: Обновляем название проекта во всех его задачах в OpenSearch
        Queue::push('search_index', ['project_id' => (int) $id]);

        json_response($updated);
    }

    // DELETE /api/projects/5
    public function destroy(string $id): void
    {
        require_role('manager');
        $offer = $this->offers->find((int) $id);
        
        if ($offer === null) {
            json_error('Предложение не найдено', 404);
        }

        if (!$this->offers->delete((int) $id)) {
            json_error('Нельзя удалить предложение, на которое есть бронирования', 409);
        }

        // Событие удаления предложения
        Events::log('offer_deleted', 'Удалено предложение №' . $id . ' «' . $offer['title'] . '»', [
            'entity_type' => 'offer',
            'entity_id'   => (int) $id,
            'details'     => ['title' => $offer['title']]
        ]);

        no_content();
    }
}