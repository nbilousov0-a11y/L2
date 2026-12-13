<?php
// bin/bench-async.php — сколько пользователь ждёт ответа: с очередью и без неё.
//
// Запуск (сервер и Redis должны работать; воркер нужен только для последнего замера, заказа отчёта, задание 5.1):
//     php bin/bench-async.php                       # по 5 запросов на режим
//     php bin/bench-async.php --n=10 --url=http://localhost:8000
//
// Скрипт под именем Игоря много раз меняет статус одной задачи (каждое изменение запускает уведомление).
//   Режим «sync»: заголовок «X-Queue-Mode: sync» просит сервер выполнить уведомление прямо в запросе (так было бы без очереди).
//   Режим «async»: обычная работа: задача кладётся в очередь, ответ приходит сразу.
// Задачи, накопившиеся в очереди во время замера, потом выполнит воркер (или bin/reset-db.php их удалит).

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');
require APP_PATH . '/autoload.php';
require APP_PATH . '/helpers.php';

$options = getopt('', ['url::', 'n::']);
$base = rtrim((string) ($options['url'] ?? 'http://localhost:8000'), '/');
$n = max(2, (int) ($options['n'] ?? 5));

// Один запрос. Возвращает [время в миллисекундах, код ответа, заголовок X-Job-Id]
function request(string $method, string $url, ?string $token, ?array $body = null, array $extra = []): array
{
    $headers = ['Accept: application/json', 'Content-Type: application/json', ...$extra];
    if ($token !== null) {
        $headers[] = 'Authorization: Bearer ' . $token;
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $headers, CURLOPT_TIMEOUT => 60,
        CURLOPT_POSTFIELDS => $body === null ? null : json_encode($body),
    ]);
    $start = hrtime(true);
    $response = curl_exec($ch);
    $ms = (hrtime(true) - $start) / 1e6;
    if ($response === false) {
        fwrite(STDERR, "Не удалось подключиться к $url. Запущен ли сервер?\n");
        exit(2);
    }
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $head = substr($response, 0, curl_getinfo($ch, CURLINFO_HEADER_SIZE));
    curl_close($ch);
    preg_match('/^x-job-id:\s*(\S+)/mi', $head, $m);
    return [$ms, $status, $m[1] ?? '-', json_decode(substr($response, strlen($head)), true)];
}

// Вход под участником: возвращает токен
function login(string $base, string $email): ?string
{
    $login = json_decode((string) @file_get_contents($base . '/api/auth/login', false, stream_context_create(['http' => [
        'method' => 'POST', 'header' => 'Content-Type: application/json', 'content' => json_encode(['email' => $email, 'password' => '123456']),
        'ignore_errors' => true,
    ]])), true);
    return $login['token'] ?? null;
}

$token = login($base, 'igor@example.com');
if ($token === null) {
    fwrite(STDERR, "Не удалось войти. Запущен ли сервер ($base) и загружена ли база (php bin/reset-db.php)?\n");
    exit(2);
}

echo "Сервер: $base. Запросов на режим: $n. «Отправка уведомления» занимает NOTIFY_SECONDS секунд (по умолчанию 2).\n\n";

$rows = [];
foreach (['sync' => ['X-Queue-Mode: sync'], 'async' => []] as $mode => $extra) {
    $times = [];
    for ($i = 0; $i < $n; $i++) {
        [, $readCode, , $current] = request('GET', $base . '/api/tasks/2', $token);
        if ($readCode !== 200) exit(2);
        $status = $current['status'] === 'done' ? 'in_progress' : 'done';             // каждый раз другой статус: иначе уведомления не будет
        [$ms, $code, $job] = request('PATCH', $base . '/api/tasks/2', $token, ['status' => $status], $extra);
        if ($code !== 200) {
            fwrite(STDERR, "PATCH вернул код $code\n");
            exit(2);
        }
        $times[] = $ms;
    }
    $rows[$mode] = $times;
    printf("режим %-5s: среднее %.0f мс, самый медленный %.0f мс, самый быстрый %.0f мс\n", $mode, array_sum($times) / $n, max($times), min($times));
}

$sync = array_sum($rows['sync']) / $n;
$async = array_sum($rows['async']) / $n;
echo "\n| Режим | Среднее время ответа, мс | Что происходит |\n|-------|-------------------------:|----------------|\n";
printf("| sync (без очереди) | %.0f | пользователь ждёт, пока отправится уведомление |\n", $sync);
printf("| async (с очередью) | %.0f | задача положена в очередь, ответ сразу; уведомление создаст воркер |\n", $async);
printf("\nОтвет с очередью быстрее в %.0f раз(а).\n", $sync / max(0.1, $async));

$manager = login($base, 'anna@example.com');
if (!$manager) exit(2);
foreach (['async' => [], 'sync' => ['X-Queue-Mode: sync']] as $mode => $extra) {
    $start = hrtime(true);
    [$ms, $code, , $report] = request('POST', $base . '/api/reports', $manager, [], $extra);
    if ($code !== 202 || !isset($report['id'])) { fwrite(STDERR, "POST reports: $code\n"); exit(2); }
    do {
        [, $code, , $state] = request('GET', $base . '/api/reports/' . $report['id'], $manager);
        if ($code !== 200 || ($state['status'] ?? '') === 'failed' || (hrtime(true)-$start)/1e9 > 120) { fwrite(STDERR, "Отчёт не готов: проверьте воркер\n"); exit(2); }
        if ($state['status'] === 'done') break;
        usleep(200000);
    } while (true);
    printf("| CSV %s | %.0f мс ответ | %.0f мс до готовности |\n", $mode, $ms, (hrtime(true)-$start)/1e6);
}
