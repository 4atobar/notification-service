<?php

namespace App\Services\Gateways;

use App\Models\Notification;

interface GatewayInterface
{
    /**
     * Отправить уведомление через внешнего провайдера.
     *
     * Возвращает true при успехе, false при временной (transient) ошибке —
     * job будет поставлен в очередь повторно.
     * Бросает GatewayPermanentException при постоянных ошибках
     * (неверный номер/email, заблокированный аккаунт и т.п.) —
     * повторные попытки в этом случае не выполняются.
     */
    public function send(Notification $notification): bool;
}
