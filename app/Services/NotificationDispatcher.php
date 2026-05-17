<?php

namespace App\Services;

use App\Jobs\SendNotificationJob;
use App\Models\Campaign;
use App\Models\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Оркестрирует массовую рассылку:
 *
 * 1. Вычислить ключ идемпотентности кампании из fingerprint запроса.
 * 2. Если кампания уже существует в БД — вернуть её без повторной постановки в очередь
 *    (дедупликация на уровне кампании).
 * 3. Иначе — создать Campaign и по одной записи Notification на каждого подписчика.
 * 4. Отправить SendNotificationJob для каждого уведомления.
 *
 * Приоритизация трафика:
 *   Используется одна очередь "notifications" с RabbitMQ x-max-priority=10.
 *   Транзакционные сообщения публикуются с priority=10, маркетинговые — с priority=1.
 *   Брокер автоматически отдаёт воркеру сообщения с наибольшим приоритетом первыми.
 */
class NotificationDispatcher
{
    // Числовые приоритеты для RabbitMQ (x-max-priority=10)
    private const PRIORITY_TRANSACTIONAL = 10;
    private const PRIORITY_MARKETING     = 1;

    public function dispatch(
        string $channel,
        string $type,
        string $message,
        array  $subscriberIds,
    ): Campaign {
        $campaignKey = $this->campaignKey($channel, $type, $message, $subscriberIds);

        // Дедупликация на уровне кампании: если тот же запрос уже был обработан —
        // вернуть существующую запись без повторной постановки job'ов в очередь.
        $existing = Campaign::where('idempotency_key', $campaignKey)->first();
        if ($existing) {
            Log::info('[Dispatcher] Повторный запрос кампании — возврат существующей.', [
                'campaign_id'     => $existing->id,
                'idempotency_key' => $campaignKey,
            ]);
            return $existing;
        }

        return DB::transaction(function () use ($channel, $type, $message, $subscriberIds, $campaignKey) {
            $campaign = Campaign::create([
                'channel'          => $channel,
                'type'             => $type,
                'message'          => $message,
                'total_recipients' => count($subscriberIds),
                'idempotency_key'  => $campaignKey,
            ]);

            // Приоритет сообщения в очереди:
            //   - transactional → 10 (RabbitMQ отдаёт первым)
            //   - marketing     → 1  (обрабатывается только когда нет более срочных)
            $priority = $type === Notification::TYPE_TRANSACTIONAL
                ? self::PRIORITY_TRANSACTIONAL
                : self::PRIORITY_MARKETING;

            foreach ($subscriberIds as $subscriberId) {
                $notifKey = $this->notificationKey($campaign->id, (string) $subscriberId);

                $notification = Notification::create([
                    'campaign_id'     => $campaign->id,
                    'subscriber_id'   => (string) $subscriberId,
                    'channel'         => $channel,
                    'type'            => $type,
                    'message'         => $message,
                    'status'          => Notification::STATUS_QUEUED,
                    'idempotency_key' => $notifKey,
                    'attempt'         => 0,
                ]);

                // Одна очередь "notifications", приоритет задаётся числом.
                // Laravel передаёт его в свойство priority AMQP-сообщения,
                // RabbitMQ сортирует по нему внутри очереди автоматически.
		$job = new SendNotificationJob($notification->id);
		$job->priority = $priority;
		dispatch($job)->onQueue('notifications');

                Log::info('[Dispatcher] Уведомление поставлено в очередь.', [
                    'notification_id' => $notification->id,
                    'subscriber_id'   => $subscriberId,
                    'priority'        => $priority,
                ]);
            }

            return $campaign;
        });
    }

    // ---------------------------------------------------------------
    // Вспомогательные методы для построения ключей
    // ---------------------------------------------------------------

    /**
     * Fingerprint всего запроса на массовую рассылку.
     * Сортировка subscriber_ids гарантирует: один и тот же набор подписчиков
     * даёт один и тот же ключ вне зависимости от порядка их передачи.
     */
    private function campaignKey(
        string $channel,
        string $type,
        string $message,
        array  $subscriberIds,
    ): string {
        $sorted = $subscriberIds;
        sort($sorted);

        return hash('sha256', implode('|', [
            $channel,
            $type,
            $message,
            implode(',', $sorted),
        ]));
    }

    /**
     * Ключ идемпотентности на уровне конкретного уведомления.
     * Используется воркером для предотвращения повторной доставки
     * при повторном получении job'а из RabbitMQ.
     */
    private function notificationKey(string $campaignId, string $subscriberId): string
    {
        return hash('sha256', $campaignId . '|' . $subscriberId);
    }
}
