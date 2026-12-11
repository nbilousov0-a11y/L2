<?php
return [
    'name' => 'Туристическое агентство',
    'debug' => true,
    'token_ttl' => 86400,

    'db' => [
    'host' => '127.0.0.1',
    'port' => '5435',     // <-- ОБЯЗАТЕЛЬНО 5433
    'name' => 'taskapp',
    'user' => 'postgres',
    'password' => 'secret', // <-- Должно быть secret
],

    'cache' => [
        'host'    => '127.0.0.1',
        'port'    => 6379,
        'prefix'  => 'booking_app:',
        'timeout' => 0.5,
    ],

    'queue' => [
        'mode'           => 'async', 
        'max_attempts'   => 3,       
        'backoff'        => 2,       
        'notify_seconds' => (float) (getenv('NOTIFY_SECONDS') !== false ? getenv('NOTIFY_SECONDS') : 2),
        'report_seconds' => (float) (getenv('REPORT_SECONDS') !== false ? getenv('REPORT_SECONDS') : 2), // <-- ДОБАВЛЕНО: задержка для уведомлений (в секундах)
    ],
];