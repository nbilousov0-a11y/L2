<?php
// app/Jobs/AiSummaryJob.php — фоновая задача «составить резюме проекта с помощью AI».
//
// Почему в фоне: запрос к модели занимает секунды, а резюме проекта ещё и собирает данные всех его задач. Пользователь не должен ждать:
// обработчик запроса (AiApiController::createProjectSummary) создаёт запись в ai_jobs и отвечает кодом 202, а воркер выполняет эту задачу.
// Данные задачи (payload): job_id — номер записи в таблице ai_jobs.

declare(strict_types=1);

namespace App\Jobs;

use App\Ai\AiException;
use App\Ai\AiFeatures;
use App\Ai\AiService;
use App\Models\AiJobRepository;
use App\Models\ProjectRepository;
use App\Models\TaskRepository;

final class AiSummaryJob
{
    public function handle(array $payload, string $jobId, int $attempt): void
    {
        $id = (int) $payload['job_id'];
        $jobs = new AiJobRepository();
        $job = $jobs->find($id);
        if ($job === null || $job['status'] === 'done') {
            return;
        }
        $jobs->markProcessing($id);
        try {
            if ($job['kind'] === 'travel_summary') {
                $prompt = \App\Ai\TravelFeatures::offerSummaryPrompt((int) $job['entity_id']);
                $feature = 'travel_summary';
                $entity = 'offer';
            } else {
                $project = (new ProjectRepository())->find((int) $job['entity_id']);
                if ($project === null) {
                    throw new \RuntimeException('Проект не найден');
                }
                $tasks = (new TaskRepository())->list('', (int) $project['id'], '', 'id', 100, 0)['rows'];
                $prompt = AiFeatures::projectSummaryPrompt($project, $tasks);
                $feature = 'project_summary';
                $entity = 'project';
            }
            $answer = AiService::ask($feature, $prompt, [
                'user_id' => $job['user_id'], 'entity_type' => $entity, 'entity_id' => (int) $job['entity_id'],
            ]);
            $jobs->markDone($id, $answer['text']);
        } catch (AiException $e) {
            $jobs->markFailed($id, 'AI-сервис: ' . \App\Ai\AiGuard::redact($e->getMessage()));
        } catch (\Throwable $e) {
            $jobs->markFailed($id, \App\Ai\AiGuard::redact($e->getMessage()));
            throw $e;
        }
    }
}
