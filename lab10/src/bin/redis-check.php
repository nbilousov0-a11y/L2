<?php
require __DIR__ . '/../app/Core/Cache.php';

use App\Core\Cache;

echo "Проверка подключения к Redis...\n";

$redis = Cache::redis();

if ($redis === null) {
    echo "❌ Ошибка: Redis недоступен!\n";
    exit(1);
}

try {
    $pong = $redis->ping();
    if ($pong === true || $pong === '+PONG') {
        $version = $redis->info()['redis_version'] ?? 'неизвестно';
        echo "✅ Redis отвечает: PONG, версия {$version}\n";
    } else {
        echo "❌ Redis ответил что-то странное.\n";
    }
} catch (Exception $e) {
    echo "❌ Ошибка при проверке: " . $e->getMessage() . "\n";
}