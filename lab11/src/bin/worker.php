<?php
// bin/worker.php — воркер очереди: берёт задачи из Redis и выполняет их.
//
// Запуск: php bin/worker.php
//         php bin/worker.php --until-empty (выполнить всё, что есть, и выйти)
//         php bin/worker.php --queue=reports (слушать конкретную очередь)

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

echo "Воркер запущен. Очередь: {$queueName}. Остановка: Ctrl+C\n";

// 1. Восстановление задач, застрявших в "в работе" после падения
$recovered = Queue::recover($queueName);
if ($recovered > 0) {
    echo "Возвращено в очередь: {$recovered}\n";
}

$running = true;

while ($running) {
    // 2. Возвращаем в очередь задачи, у которых прошла пауза (для повторов)
    Queue::promote($queueName);

    // 3. Берём задачу (ждём до 2 секунд)
    $reserved = Queue::reserve($queueName, 2);
    
    if ($reserved === null) {
        if ($untilEmpty) {
            // Если задач нет и мы в режиме --until-empty, выходим
            break;
        }
        continue; // Если задач нет, просто идём на следующий круг
    }

    [$job, $raw] = $reserved;
    
    // 4. Выполняем задачу
    try {
        echo "Выполняю задачу {$job['id']} (тип: {$job['type']})... ";
        
        Jobs::run($job); // Вызов нужного класса-обработчика
        
        Queue::ack($raw, $queueName); // Подтверждаем, что задача выполнена
        echo "успешно.\n";
        
    } catch (Throwable $e) {
        // 5. Обработка ошибки
        $result = Queue::fail($job, $raw, $e->getMessage(), $queueName);
        echo "ОШИБКА: " . $e->getMessage() . " (результат: {$result})\n";
    }
}

echo "Воркер остановлен.\n";