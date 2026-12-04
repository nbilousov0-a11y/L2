<?php
// app/Core/Events.php — журнал событий приложения.

declare(strict_types=1);

namespace App\Core;

final class Events
{
    // Типы событий под предметную область "Туристическое агентство"
    public const TYPES = [
        'login'           => 'auth',     // успешный вход
        'logout'          => 'auth',     // выход
        'login_failed'    => 'auth',     // неудачная попытка входа
        'booking_created' => 'data',     // создание бронирования
        'booking_updated' => 'data',     // изменение бронирования
        'booking_deleted' => 'data',     // удаление бронирования
        'offer_created'   => 'data',     // создание предложения
        'offer_updated'   => 'data',     // изменение предложения
        'offer_deleted'   => 'data',     // удаление предложения
        'server_error'    => 'system',   // ответ 500 или 503
    ];

    public const SECRET_KEYS = ['password', 'password_hash', 'token', 'authorization', 'secret'];

    public static function requestId(): string
    {
        static $id = null;
        return $id ??= bin2hex(random_bytes(8));
    }

    // Записывает событие в журнал.
    public static function log(string $type, string $description, array $options = []): void
    {
        try {
            if (!isset(self::TYPES[$type])) {
                error_log('Журнал событий: неизвестный тип «' . $type . '»');
                return;
            }
            $userId = array_key_exists('user_id', $options) ? $options['user_id'] : (current_user()['id'] ?? null);
            $details = self::clean($options['details'] ?? []);

            $stmt = Database::connection()->prepare(
                'INSERT INTO events (type, category, user_id, entity_type, entity_id, description, details, ip, request_id)
                 VALUES (:type, :category, :user_id, :entity_type, :entity_id, :description, :details, :ip, :request_id)'
            );
            $stmt->execute([
                'type'        => $type,
                'category'    => self::TYPES[$type],
                'user_id'     => $userId,
                'entity_type' => $options['entity_type'] ?? null,
                'entity_id'   => $options['entity_id'] ?? null,
                'description' => $description,
                'details'     => json_encode($details === [] ? new \stdClass() : $details, JSON_UNESCAPED_UNICODE),
                'ip'          => $_SERVER['REMOTE_ADDR'] ?? null,
                'request_id'  => self::requestId(),
            ]);
        } catch (\Throwable $e) {
            error_log('Журнал событий: не удалось записать «' . $type . '»: ' . $e->getMessage());
        }
    }

    // Удаляет секреты из details
    public static function clean(array $details): array
    {
        $clean = [];
        foreach ($details as $key => $value) {
            if (is_string($key) && in_array(strtolower($key), self::SECRET_KEYS, true)) {
                continue;
            }
            $clean[$key] = is_array($value) ? self::clean($value) : $value;
        }
        return $clean;
    }
}