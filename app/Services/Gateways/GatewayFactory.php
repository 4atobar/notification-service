<?php

namespace App\Services\Gateways;

use InvalidArgumentException;

class GatewayFactory
{
    public function __construct(
        private readonly SmsGateway   $smsGateway,
        private readonly EmailGateway $emailGateway,
    ) {}

    public function make(string $channel): GatewayInterface
    {
        return match ($channel) {
            'sms'   => $this->smsGateway,
            'email' => $this->emailGateway,
            default => throw new InvalidArgumentException("Unknown channel: [{$channel}]"),
        };
    }
}
