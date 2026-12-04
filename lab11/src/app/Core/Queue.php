<?php
declare(strict_types=1);

namespace App\Core;

use Redis;
use RedisException;

final class Queue
{
    // Используем общий метод подключения из Cache, чтобы не дублировать настройки
    private static function redis(): Redis
    {
        $redis = Cache::redis();
        if ($redis === null) {
            throw new \RuntimeException('Очередь недоступна: Redis не отвечает', 503);
        }
        return $redis;
    }

    private static function key(string $queue, string $part = ''): string
    {
        return 'queue:' . $queue . ($part === '' ? '' : ':' . $part);
    }

    // TODO 1.1: Постановка в очередь
    public static function push(string $type, array $payload = [], string $queue = 'default'): string
    {
        $job = [
            'id'         => bin2hex(random_bytes(8)),
            'type'       => $type,
            'payload'    => $payload,
            'attempts'   => 0,
            'created_at' => date('c'),
        ];
        
        $json = json_encode($job, JSON_UNESCAPED_UNICODE);
        self::redis()->lPush(self::key($queue), $json);
        
        return $job['id'];
    }

    // TODO 1.2: Получение задачи (BLMOVE)
    public static function reserve(string $queue = 'default', int $timeout = 2): ?array
    {
        $raw = self::redis()->blmove(self::key($queue), self::key($queue, 'processing'), 'RIGHT', 'LEFT', $timeout);
        
        if ($raw === false) {
            return null;
        }
        
        return [json_decode($raw, true), $raw];
    }

    // TODO 1.3: Подтверждение (ack)
    public static function ack(string $raw, string $queue = 'default'): void
    {
        self::redis()->lRem(self::key($queue, 'processing'), $raw, 1);
    }

    // TODO 3.2: Обработка ошибок
    public static function fail(array $job, string $raw, string $error, string $queue = 'default'): string
    {
        $job['attempts']++;
        $job['error'] = $error;
        $json = json_encode($job, JSON_UNESCAPED_UNICODE);
        $redis = self::redis();
        
        // Получаем настройки из конфига (или используем значения по умолчанию)
        $maxAttempts = 3; // По умолчанию 3 попытки
        $backoff = 2;     // Базовая пауза 2 секунды

        if ($job['attempts'] >= $maxAttempts) {
            $redis->lPush(self::key($queue, 'dead'), $json);
            $result = 'dead';
        } else {
            $delay = $backoff * (2 ** ($job['attempts'] - 1));
            $redis->zAdd(self::key($queue, 'delayed'), time() + $delay, $json);
            $result = 'retry';
        }
        
        self::ack($raw, $queue);
        return $result;
    }

    // TODO 3.3: Восстановление после сбоя
    public static function recover(string $queue = 'default'): int
    {
        $count = 0;
        $redis = self::redis();
        while ($redis->lMove(self::key($queue, 'processing'), self::key($queue), 'LEFT', 'RIGHT') !== false) {
            $count++;
        }
        return $count;
    }

    // ГОТОВО: Возвращает задачи из delayed в очередь
    public static function promote(string $queue = 'default'): int
    {
        $redis = self::redis();
        $moved = 0;
        foreach ($redis->zRangeByScore(self::key($queue, 'delayed'), '-inf', (string) time()) as $raw) {
            if ($redis->zRem(self::key($queue, 'delayed'), $raw) > 0) {
                $redis->lPush(self::key($queue), $raw);
                $moved++;
            }
        }
        return $moved;
    }

    // ГОТОВО: Статистика
    public static function stats(string $queue = 'default'): array
    {
        $redis = self::redis();
        return [
            'waiting'    => (int) $redis->lLen(self::key($queue)),
            'processing' => (int) $redis->lLen(self::key($queue, 'processing')),
            'delayed'    => (int) $redis->zCard(self::key($queue, 'delayed')),
            'dead'       => (int) $redis->lLen(self::key($queue, 'dead')),
        ];
    }

    // ГОТОВО: Просмотр мертвых задач
    public static function dead(string $queue = 'default'): array
    {
        return array_map(fn(string $raw): array => json_decode($raw, true), self::redis()->lRange(self::key($queue, 'dead'), 0, -1));
    }

    // ГОТОВО: Очистка очереди
    public static function flush(string $queue = 'default'): void
    {
        self::redis()->del(self::key($queue), self::key($queue, 'processing'), self::key($queue, 'delayed'), self::key($queue, 'dead'));
    }
}