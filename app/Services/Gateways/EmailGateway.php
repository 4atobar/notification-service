<?php

namespace App\Services\Gateways;

use App\Models\Notification;
use Illuminate\Support\Facades\Log;

/**
 * Заглушка Email-шлюза — имитирует работу внешнего Email-провайдера.
 *
 */
class EmailGateway implements GatewayInterface
{
    private const INVALID_DOMAINS = ['invalid.tld', 'nonexistent.example'];

    public function send(Notification $notification): bool
    {
        $subscriberId = $notification->subscriber_id;

        Log::info('[EmailGateway] Sending Email', [
            'notification_id' => $notification->id,
            'subscriber_id'   => $subscriberId,
            'attempt'         => $notification->attempt,
        ]);

        // Постоянная ошибка для subscriber_id с явно невалидными доменами
        if ($this->isPermanentlyInvalid($subscriberId)) {
            throw new GatewayPermanentException(
                "Email-шлюз отклонил подписчика [{$subscriberId}]: неверный или несуществующий email."
            );
        }

        // Настраиваемый коэффициент временных сбоев
        $failureRate = (float) config('notification.gateway_failure_rate', 0.0);
        if ($failureRate > 0 && (mt_rand() / mt_getrandmax()) < $failureRate) {
            Log::warning('[EmailGateway] Временный сбой (симуляция)', [
                'notification_id' => $notification->id,
            ]);
            return false;
        }

        Log::info('[EmailGateway] Email accepted by provider', [
            'notification_id' => $notification->id,
        ]);

        return true;
    }

    private function isPermanentlyInvalid(string $subscriberId): bool
    {
        foreach (self::INVALID_DOMAINS as $domain) {
            if (str_ends_with($subscriberId, '@' . $domain)) {
                return true;
            }
        }
        return false;
    }
}
