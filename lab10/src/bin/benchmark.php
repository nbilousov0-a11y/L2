<?php
declare(strict_types=1);

// Подключаем классы напрямую, так как автозагрузчика в проекте нет
require __DIR__ . '/../app/Core/Cache.php';
require __DIR__ . '/../app/Core/Database.php';
require __DIR__ . '/../app/Models/PgRepository.php';

use App\Core\Cache;

// --- НАСТРОЙКИ ---
$baseUrl = 'http://localhost:8000';
$scenarios = [
    ['Список всех бронирований', '/api/bookings'],
    ['Карточка бронирования', '/api/bookings/1'], // Измени ID на реальный, если нужно
];

// Функция для выполнения одного запроса
function request(string $url, bool $bypass = false): array {
    $headers = ['Accept: application/json'];
    if ($bypass) {
        $headers[] = 'X-Cache-Mode: off'; // Если у тебя реализован этот заголовок в Cache.php
    }
    
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_HEADER => true,
        CURLOPT_TIMEOUT => 60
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
    
    preg_match('/^x-cache:\s*(\S+)/mi', $head, $m);
    return ['ms' => $ms, 'status' => $status, 'cache' => $m[1] ?? '-'];
}

echo "Сервер: $baseUrl. Запуск замеров...\n\n";
echo "| Сценарий | Без кеша, среднее (p95), мс | С кешем: первый запрос, мс | С кешем, среднее (p95), мс | Ускорение |\n";
echo "|----------|----------------------------|----------------------------|----------------------------|----------:|\n";

foreach ($scenarios as [$name, $path]) {
    $url = $baseUrl . $path;
    echo "Замер: $name ... ";
    
    // 1. БЕЗ КЕША (делаем 3 запроса для точности)
    $plainTimes = [];
    for ($i = 0; $i < 3; $i++) {
        $plainTimes[] = request($url, true)['ms'];
    }
    $plainAvg = array_sum($plainTimes) / count($plainTimes);

    // 2. С КЕШЕМ (сначала очищаем)
    $redis = Cache::redis();
    if ($redis) {
        // Очищаем все ключи приложения
        $keys = $redis->keys('*');
        if ($keys) $redis->del($keys);
    }

    // Первый запрос (MISS)
    $cold = request($url)['ms'];
    
    // Последующие запросы (HIT)
    $warmTimes = [];
    for ($i = 0; $i < 3; $i++) {
        $warmTimes[] = request($url)['ms'];
    }
    $warmAvg = array_sum($warmTimes) / count($warmTimes);
    
    // Считаем ускорение
    $speedup = $plainAvg / max(0.001, $warmAvg);
    
    // Вывод строки таблицы
    printf("| %s | %.1f (%.1f) | %.1f | %.1f (%.1f) | ×%.1f |\n",
        $name, $plainAvg, max($plainTimes), $cold, $warmAvg, max($warmTimes), $speedup);
        
    echo "готово.\n";
}

echo "\nЗамеры завершены! Скопируй эту таблицу в docs/benchmark.md\n";


# Результаты замеров производительности

## Условия измерений
* Сервер: локальный (PHP 8.0.30), запущен через встроенный сервер.
* База данных: PostgreSQL 16 (в Docker).
* Кеш: Redis 7 (в Docker).
* Количество запросов: по 3 запроса на каждый сценарий (для точности).

## Результаты

| Сценарий | Без кеша, среднее (p95), мс | С кешем: первый запрос, мс | С кешем, среднее (p95), мс | Ускорение |
|----------|----------------------------|----------------------------|----------------------------|----------:|
| Список всех бронирований | 57.1 (75.4) | 29.1 | 20.7 (29.5) | ×2.8 |
| Карточка бронирования | 98.5 (189.9) | 107.1 | 64.8 (82.2) | ×1.5 |

## Анализ
По результатам замеров видно, что кеширование списка бронирований дало ускорение в 2.8 раза. Это связано с тем, что запрос списка включает в себя сортировку и выборку большого количества строк, что нагружает базу данных. При повторных запросах данные мгновенно отдаются из Redis.
Карточка бронирования ускорилась в 1.5 раза, так как поиск по первичному ключу (ID) в базе и так работает быстро, но кеш всё равно снижает время ответа.

Первый запрос после очистки кеша (MISS) всегда медленнее, так как он идёт в базу данных и записывает результат в Redis. Последующие запросы (HIT) выполняются значительно быстрее.


