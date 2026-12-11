<?php

namespace App\Core;

use Redis;
use RedisException;
use Exception;

class Cache
{
    private static ?Redis $redis = null;

    public static function redis(): ?Redis
    {
        if (self::$redis !== null) {
            return self::$redis;
        }

        try {
            $redis = new Redis();
            // Подключаемся к Redis (порт 6379)
            $redis->connect('127.0.0.1', 6379, 0.5);
            
            // Префикс для ключей
            $redis->setOption(Redis::OPT_PREFIX, 'booking_app:');
            
            self::$redis = $redis;
            return self::$redis;
        } catch (Exception $e) {
            return null; // Если Redis недоступен, работаем без кеша
        }
    }

    public static function get(string $key): mixed
    {
        $redis = self::redis();
        if ($redis === null) return null;

        try {
            $value = $redis->get($key);
            return $value === false ? null : json_decode($value, true);
        } catch (RedisException $e) {
            return null;
        }
    }

    public static function set(string $key, mixed $value, int $ttl = 60): void
    {
        $redis = self::redis();
        if ($redis === null) return;

        try {
            $redis->setex($key, $ttl, json_encode($value));
        } catch (RedisException $e) {}
    }

    public static function remember(string $key, int $ttl, callable $callback): mixed
    {
        if (config('debug') && ($_SERVER['HTTP_X_CACHE_MODE'] ?? '') === 'off') { header('X-Cache: BYPASS'); return $callback(); }
        $cached = self::get($key);
        if ($cached !== null) {
            header('X-Cache: HIT');
            return $cached;
        }

        header('X-Cache: MISS');
        $data = $callback();

        if ($data !== null && $data !== false) {
            self::set($key, $data, $ttl);
        }

        return $data;
    }

    /**
     * Возвращает текущую версию ключей (для инвалидации списков)
     */
    public static function version(string $key): int
    {
        $redis = self::redis();
        if ($redis === null) {
            return 1; // если Redis нет, всегда 1
        }
        try {
            $val = $redis->get($key);
            return $val === false ? 1 : (int) $val;
        } catch (Exception $e) {
            return 1;
        }
    }

    /**
     * Метод для очистки кеша (нужен для скрипта reset-db.php)
     */
    public static function flushApp(): int
    {
        $redis = self::redis();
        if ($redis === null) return 0;

        try {
            // Находим все ключи с нашим префиксом и удаляем их
            $keys = $redis->rawCommand('KEYS', 'booking_app:*');
            if (!empty($keys)) {
                return (int) $redis->del(array_map(fn($k) => str_starts_with($k, 'booking_app:') ? substr($k, 12) : $k, $keys));
            }
        } catch (Exception $e) {
            // Игнорируем ошибки очистки
        }
        return 0;
    }
    public static function forget(string ...$keys): void { $r = self::redis(); if ($r) $r->del($keys); }
    public static function bump(string $key): void { $r = self::redis(); if ($r) { $r->setnx($key, 1); $r->incr($key); } }
}
