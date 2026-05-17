<?php

namespace App\Services\Gateways;

use App\Models\Notification;
use Illuminate\Support\Facades\Log;

/**
 * Заглушка SMS-шлюза — имитирует работу внешнего SMS-провайдера.
 *
 * Учитывает переменную окружения GATEWAY_FAILURE_RATE, что позволяет
 * интеграционным тестам проверять логику retry и discard.
 */
class SmsGateway implements GatewayInterface
{
    // Номера, начинающиеся с этих префиксов, считаются невалидными (постоянная ошибка)
    private const INVALID_PREFIXES = ['000', '999'];

    public function send(Notification $notification): bool
    {
        $subscriberId = $notification->subscriber_id;

        Log::info('[SmsGateway] Sending SMS', [
            'notification_id' => $notification->id,
            'subscriber_id'   => $subscriberId,
            'attempt'         => $notification->attempt,
        ]);

        // Постоянная ошибка для заведомо невалидных subscriber_id
        if ($this->isPermanentlyInvalid($subscriberId)) {
            throw new GatewayPermanentException(
                "SMS-шлюз отклонил подписчика [{$subscriberId}]: неверный или несуществующий номер."
            );
        }

        // Симуляция временных сбоев согласно заданному коэффициенту ошибок
        $failureRate = (float) config('notification.gateway_failure_rate', 0.0);
        if ($failureRate > 0 && (mt_rand() / mt_getrandmax()) < $failureRate) {
            Log::warning('[SmsGateway] Временный сбой (симуляция)', [
                'notification_id' => $notification->id,
            ]);
            return false;
        }

        // Симуляция сетевой задержки (отключена в тестовом окружении через конфиг)
        if (config('notification.gateway_simulate_latency', false)) {
            usleep(random_int(50_000, 200_000)); // 50–200 мс
        }

        Log::info('[SmsGateway] SMS accepted by provider', [
            'notification_id' => $notification->id,
        ]);

        return true;
    }

    private function isPermanentlyInvalid(string $subscriberId): bool
    {
        foreach (self::INVALID_PREFIXES as $prefix) {
            if (str_starts_with($subscriberId, $prefix)) {
                return true;
            }
        }
        return false;
    }
}
