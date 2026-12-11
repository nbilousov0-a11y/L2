<?php

namespace App\Core;

use Redis;
use RedisException;
use Exception;

class Cache
{
    private static ?Redis $redis = null;

    /**
     * TODO 1.1: Подключение к Redis
     */
    public static function redis(): ?Redis
    {
        if (self::$redis !== null) {
            return self::$redis;
        }

        try {
            $redis = new Redis();
            // Подключаемся к локальному Redis (Docker пробросил порт 6379)
            // Таймаут 0.5 сек, чтобы если Redis упал, приложение не зависало
            $redis->connect('127.0.0.1', 6379, 0.5);
            
            // Префикс для ключей, чтобы не смешивать с другими приложениями
            $redis->setOption(Redis::OPT_PREFIX, 'taskapp:');
            
            self::$redis = $redis;
            return self::$redis;
        } catch (Exception $e) {
            // Если Redis недоступен, возвращаем null (работаем без кеша)
            return null;
        }
    }

    /**
     * TODO 2.1: Получить значение из кеша
     */
    public static function get(string $key): mixed
    {
        $redis = self::redis();
        if ($redis === null) {
            return null;
        }

        try {
            $value = $redis->get($key);
            if ($value === false) {
                return null;
            }
            return json_decode($value, true);
        } catch (RedisException $e) {
            return null;
        }
    }

    /**
     * TODO 2.1: Записать значение в кеш с TTL
     */
    public static function set(string $key, mixed $value, int $ttl = 60): void
    {
        $redis = self::redis();
        if ($redis === null) {
            return;
        }

        try {
            $redis->setex($key, $ttl, json_encode($value));
        } catch (RedisException $e) {
            // Игнорируем ошибки записи в кеш
        }
    }

    /**
     * TODO 2.2: Главный метод — алгоритм cache-aside
     */
    public static function remember(string $key, int $ttl, callable $callback): mixed
    {
        // 1. Проверяем кеш
        $cached = self::get($key);
        if ($cached !== null) {
            // HIT: данные есть в кеше
            header('X-Cache: HIT');
            return $cached;
        }

        // MISS: данных нет, идём в базу
        header('X-Cache: MISS');
        $data = $callback();

        // 2. Сохраняем в кеш (если данные не пустые)
        if ($data !== null && $data !== false) {
            self::set($key, $data, $ttl);
        }

        return $data;
    }
}