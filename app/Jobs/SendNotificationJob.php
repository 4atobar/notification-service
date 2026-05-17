<?php

namespace App\Jobs;

use App\Models\Notification;
use App\Services\DeduplicationService;
use App\Services\Gateways\GatewayFactory;
use App\Services\Gateways\GatewayPermanentException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Обрабатывает одно уведомление:
 *
 * 1. Дедупликация на уровне воркера через Redis (exactly-once поверх at-least-once).
 * 2. Вызов соответствующего шлюза-заглушки.
 * 3. При успехе → статус SENT, затем DELIVERED.
 * 4. При временной ошибке → бросает исключение, запуская механизм retry Laravel.
 * 5. При постоянной ошибке → статус DISCARDED, повторная постановка в очередь не происходит.
 *
 */

#[Tries(3)]     // максимальное число попыток доставки
#[Backoff(60)]  // задержка перед retry (секунды)
#[Timeout(120)] // таймаут выполнения одного job'а (секунды)
class SendNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public readonly string $notificationId,
    ) {}

    // ---------------------------------------------------------------

    public function handle(
        GatewayFactory       $gatewayFactory,
        DeduplicationService $deduplicationService,
    ): void {
        $notification = Notification::findOrFail($this->notificationId);

        // Защита 1: пропустить, если уведомление уже в терминальном статусе (delivered / discarded).
        // Обрабатывает случай повторной доставки RabbitMQ после перезапуска брокера.
        if ($notification->isTerminal()) {
            Log::info('[Job] Уведомление уже в терминальном статусе, пропуск.', [
                'notification_id' => $notification->id,
                'status'          => $notification->status,
            ]);
            return;
        }

        // Защита 2: дедупликация на уровне воркера через Redis.
        // Предотвращает двойную обработку при повторной доставке RabbitMQ job'а,
        // который уже был обработан, но не был ACK-нут вовремя (например, после сбоя).
        if (! $deduplicationService->acquire($notification->idempotency_key)) {
            Log::info('[Job] Обнаружена повторная доставка через Redis, пропуск.', [
                'notification_id' => $notification->id,
                'idempotency_key' => $notification->idempotency_key,
            ]);
            return;
        }

        // Увеличиваем счётчик попыток
        $notification->increment('attempt');

        try {
            $gateway = $gatewayFactory->make($notification->channel);
            $success = $gateway->send($notification);

            if ($success) {
                $notification->markSent();
                // В реальной системе статус DELIVERED приходил бы через webhook от провайдера.
                // Здесь ставим его сразу после успешного вызова шлюза, чтобы сохранить
                // реалистичность мока без лишней сложности.
                $notification->markDelivered();

                Log::info('[Job] Уведомление успешно доставлено.', [
                    'notification_id' => $notification->id,
                ]);
            } else {
                // Временная ошибка — снять Redis-лок, чтобы retry мог пройти
                $deduplicationService->release($notification->idempotency_key);

                Log::warning('[Job] Временный сбой шлюза, будет повтор.', [
                    'notification_id' => $notification->id,
                    'attempt'         => $notification->attempt,
                ]);

                // Выбрасываем исключение — Laravel вернёт job в очередь через задержку из #[Backoff]
                throw new \RuntimeException('Шлюз вернул временную ошибку.');
            }
        } catch (GatewayPermanentException $e) {
            // Постоянная ошибка — немедленно дисквалифицировать, без retry
            $notification->markDiscarded($e->getMessage());

            Log::error('[Job] Постоянный сбой шлюза, уведомление отброшено.', [
                'notification_id' => $notification->id,
                'reason'          => $e->getMessage(),
            ]);

            // Завершаем job без исключения, чтобы он не попал в повторную очередь
            $this->delete();
        }
    }

    /**
     * Вызывается Laravel, когда все попытки retry исчерпаны.
     * На этом этапе отказываемся от доставки и переводим уведомление в статус discarded.
     */
    public function failed(Throwable $exception): void
    {
        $notification = Notification::find($this->notificationId);

        if ($notification && ! $notification->isTerminal()) {
            $notification->markDiscarded(
                'Все попытки retry исчерпаны: ' . $exception->getMessage()
            );
        }

        Log::error('[Job] Уведомление окончательно провалено после всех попыток retry.', [
            'notification_id' => $this->notificationId,
            'error'           => $exception->getMessage(),
        ]);
    }
}
