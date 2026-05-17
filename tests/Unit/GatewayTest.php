<?php

namespace Tests\Unit;

use App\Models\Notification;
use App\Services\Gateways\EmailGateway;
use App\Services\Gateways\GatewayPermanentException;
use App\Services\Gateways\SmsGateway;
use Tests\TestCase;

class GatewayTest extends TestCase
{
    // ---------------------------------------------------------------
    // SmsGateway
    // ---------------------------------------------------------------

    public function test_sms_gateway_succeeds_for_valid_subscriber(): void
    {
        $gateway      = new SmsGateway();
        $notification = $this->makeNotification('sms', 'user-valid');

        $this->assertTrue($gateway->send($notification));
    }

    public function test_sms_gateway_throws_permanent_exception_for_invalid_prefix(): void
    {
        $gateway      = new SmsGateway();
        $notification = $this->makeNotification('sms', '000-bad');

        $this->expectException(GatewayPermanentException::class);
        $gateway->send($notification);
    }

    public function test_sms_gateway_throws_for_999_prefix(): void
    {
        $gateway      = new SmsGateway();
        $notification = $this->makeNotification('sms', '999-also-bad');

        $this->expectException(GatewayPermanentException::class);
        $gateway->send($notification);
    }

    // ---------------------------------------------------------------
    // EmailGateway
    // ---------------------------------------------------------------

    public function test_email_gateway_succeeds_for_valid_address(): void
    {
        $gateway      = new EmailGateway();
        $notification = $this->makeNotification('email', 'user@valid.com');

        $this->assertTrue($gateway->send($notification));
    }

    public function test_email_gateway_throws_permanent_exception_for_invalid_domain(): void
    {
        $gateway      = new EmailGateway();
        $notification = $this->makeNotification('email', 'user@invalid.tld');

        $this->expectException(GatewayPermanentException::class);
        $gateway->send($notification);
    }

    // ---------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------

    private function makeNotification(string $channel, string $subscriberId): Notification
    {
        /** @var Notification $n */
        $n = new Notification();
        $n->id            = \Ramsey\Uuid\Uuid::uuid4()->toString();
        $n->channel       = $channel;
        $n->subscriber_id = $subscriberId;
        $n->message       = 'Test message';
        $n->attempt       = 0;
        return $n;
    }
}
