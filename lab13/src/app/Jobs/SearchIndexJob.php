<?php
// app/Jobs/SearchIndexJob.php

declare(strict_types=1);

namespace App\Jobs;

use App\Core\Search;

final class SearchIndexJob
{
    public function handle(array $payload, string $jobId, int $attempt): void
    {
        if (isset($payload['project_id'])) {
            $docs = Search::projectDocuments((int) $payload['project_id']);
            if ($docs) {
                Search::bulk($docs, Search::alias());
                Search::request('POST', '/' . Search::alias() . '/_refresh');
            }
            return;
        }

        $taskId = (int) $payload['task_id'];
        $doc = Search::taskDocument($taskId);
        if ($doc === null) {
            Search::deleteDocument($taskId);
        } else {
            Search::indexDocument($doc);
        }
    }
}