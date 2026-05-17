<?php

namespace App\Services;

use Illuminate\Support\Facades\Redis;

/**
 * Защищает от повторной доставки уведомлений с помощью Redis SET NX.
 *
 * Формат ключа: dedup:{idempotency_key}
 * TTL:настраивается (по умолчанию 24 ч) — покрывает окно,
 *                в течение которого вызывающий сервис может повторить тот же запрос.
 *
 * Семантика:
 *   - acquire() → true: первый раз видим этот ключ, можно обрабатывать.
 *   - acquire() → false : уже обработано, пропустить молча.
 *
 * Обеспечивает exactly-once доставку на уровне бизнес-логики поверх
 * семантики at-least-once от RabbitMQ.
 */
class DeduplicationService
{
    private const PREFIX = 'dedup:';

    public function __construct(
        private readonly int $ttl,
    ) {}

    /**
     * Попытка захватить блокировку дедупликации.
     * Возвращает true, если ключ встречается впервые (продолжать обработку).
     * Возвращает false, если ключ уже существует (дубликат — пропустить).
     */
    public function acquire(string $idempotencyKey): bool
    {
        $redisKey = self::PREFIX . $idempotencyKey;

        // SET key value NX EX ttl — атомарная операция, без гонки
        $result = Redis::set($redisKey, '1', 'EX', $this->ttl, 'NX');

        return $result !== null && $result !== false;
    }

    /**
     * Проверить наличие блокировки без её захвата.
     * Используется для дедупликации на уровне HTTP-запроса.
     */
    public function isDuplicate(string $idempotencyKey): bool
    {
        return (bool) Redis::exists(self::PREFIX . $idempotencyKey);
    }

    /**
     * Явно снять блокировку (например, при ошибке job'а перед retry).
     */
    public function release(string $idempotencyKey): void
    {
        Redis::del(self::PREFIX . $idempotencyKey);
    }
}
