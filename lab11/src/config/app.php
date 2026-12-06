<?php
return [
    'name' => 'Туристическое агентство',
    'debug' => true,

    'db' => [
    'host' => '127.0.0.1',
    'port' => '5433',     // <-- ОБЯЗАТЕЛЬНО 5433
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
        'notify_seconds' => 1, // <-- ДОБАВЛЕНО: задержка для уведомлений (в секундах)
    ],
];