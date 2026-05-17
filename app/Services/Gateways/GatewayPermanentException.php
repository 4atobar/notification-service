<?php

namespace App\Services\Gateways;

use RuntimeException;

/**
 * Выбрасывается, когда шлюз отклоняет сообщение без возможности повтора.
 * Примеры: неверный номер телефона, несуществующий email,
 *          заблокированный аккаунт, получатель в спам-листе.
 *
 * Job, поймавший это исключение, НЕ должен повторяться —
 * уведомление переводится в статус DISCARDED немедленно.
 */
class GatewayPermanentException extends RuntimeException {}
