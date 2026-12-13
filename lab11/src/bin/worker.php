<?php
// bin/worker.php — воркер очереди: берёт задачи из Redis и выполняет их.
//
// Запуск: php bin/worker.php
//         php bin/worker.php --until-empty
//         php bin/worker.php --queue=reports

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
require __DIR__ . '/../app/helpers.php';

require __DIR__ . '/../app/Core/Cache.php';
require __DIR__ . '/../app/Core/Queue.php';
require __DIR__ . '/../app/Core/Database.php';
require __DIR__ . '/../app/Jobs/Jobs.php';
require __DIR__ . '/../app/Jobs/NotificationJob.php';
require __DIR__ . '/../app/Jobs/ReportJob.php';
require __DIR__ . '/../app/Jobs/DemoJob.php';

use App\Core\Queue;
use App\Jobs\Jobs;

$options = getopt('', ['until-empty', 'queue::']);
$queueName = $options['queue'] ?? 'default';
$untilEmpty = isset($options['until-empty']);

$running = true;

// Корректная остановка воркера
if (function_exists('pcntl_async_signals')) {
    pcntl_async_signals(true);

    pcntl_signal(SIGTERM, function () use (&$running) {
        $running = false;
    });

    pcntl_signal(SIGINT, function () use (&$running) {
        $running = false;
    });
}

echo "Воркер запущен. Очередь: {$queueName}. Остановка: Ctrl+C\n";

// Восстановление задач после сбоя
$recovered = Queue::recover($queueName);

if ($recovered > 0) {
    echo "возвращено в очередь: {$recovered}\n";
}

while ($running) {

    // Возвращаем отложенные задачи
    Queue::promote($queueName);

    // Получаем задачу
    $reserved = Queue::reserve($queueName, 2);

    if ($reserved === null) {

        if ($untilEmpty) {
            $stats = Queue::stats($queueName);

            if (
                $stats['waiting'] === 0 &&
                $stats['processing'] === 0 &&
                $stats['delayed'] === 0
            ) {
                break;
            }
        }

        continue;
    }

    [$job, $raw] = $reserved;

    $started = microtime(true);

    try {
        echo "Выполняю задачу {$job['id']} (тип: {$job['type']})... ";

        Jobs::run($job);

        Queue::ack($raw, $queueName);

        $elapsed = microtime(true) - $started;

        printf("готово за %.2f с\n", $elapsed);

    } catch (Throwable $e) {

        $result = Queue::fail(
            $job,
            $raw,
            $e->getMessage(),
            $queueName
        );

        echo "ОШИБКА: " . $e->getMessage();

        if ($result === 'retry') {
            echo " — повтор позже\n";
        } elseif ($result === 'dead') {
            echo " — в мёртвую очередь\n";
        } else {
            echo " — {$result}\n";
        }
    }
}

echo "воркер остановлен.\n";