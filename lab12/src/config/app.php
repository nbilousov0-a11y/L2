<?php
// config/app.php — настройки приложения. Файл возвращает массив.

return [
    'name'         => 'Задачи команды',
    'debug'        => true,
    'token_ttl'    => 7200,
    'cors_origins' => [],

    // Подключение к PostgreSQL.
    // ВАЖНО: мы жестко ставим порт 5433, так как порт 5432 занят вашей локальной базой (видно в DBeaver).
    'db' => [
        'host'     => '127.0.0.1',
        'port'     => 5433, // <--- ИЗМЕНЕНО НА 5433
        'name'     => 'taskapp',
        'user'     => 'postgres',
        'password' => 'secret',
    ],

    // Кеш в Redis.
    'cache' => [
        'enabled' => true,
        'host'    => '127.0.0.1',
        'port'    => 6379,
        'prefix'  => 'taskapp:',
        'timeout' => 0.5,
    ],

    // Очередь фоновых задач в Redis (лабораторная работа №11).
    'queue' => [
        'mode'           => 'async',
        'host'           => '127.0.0.1',
        'port'           => 6379,
        'prefix'         => 'taskapp:',
        'timeout'        => 0.5,
        'read_timeout'   => 10,
        'max_attempts'   => 3,
        'backoff'        => 2,
        'notify_seconds' => 2,
        'report_seconds' => 2,
    ],
];