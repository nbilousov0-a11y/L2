<?php
return [
    'name' => 'Туристическое агентство',
    'db' => [
        'host'     => getenv('DB_HOST') ?: '127.0.0.1',
        'port'     => (int) (getenv('DB_PORT') ?: 5432),
        'name'     => getenv('DB_NAME') ?: 'taskdb', // Имя базы по умолчанию
        'user'     => getenv('DB_USER') ?: 'postgres',
        'password' => getenv('DB_PASSWORD') ?: '050579', // Пароль по умолчанию
    ]
];