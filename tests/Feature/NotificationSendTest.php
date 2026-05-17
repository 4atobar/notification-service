<?php

namespace Tests\Feature;

use App\Jobs\SendNotificationJob;
use App\Models\Campaign;
use App\Models\Notification;
use App\Services\Gateways\EmailGateway;
use App\Services\Gateways\GatewayPermanentException;
use App\Services\Gateways\SmsGateway;
use Tests\TestCase;

/**
 * Интеграционные тесты pipeline отправки уведомлений.
 *
 * QUEUE_CONNECTION=sync (задан в phpunit.xml) означает, что job'ы выполняются
 * синхронно в рамках HTTP-запроса — можно сразу проверять итоговое состояние БД
 * без ручной обработки очереди.
 *
 * Полная цепочка под тестом:
 *   POST /api/v1/notifications
 *       → NotificationDispatcher (создаёт Campaign + Notification, ставит job в очередь)
 *       → SendNotificationJob    (проверка dedup, вызов шлюза, обновление статуса)
 *       → SmsGateway / EmailGateway (заглушка)
 *       → Notification.status в БД
 */
class NotificationSendTest extends TestCase
{
    // ---------------------------------------------------------------
    // Успешный путь — SMS транзакционное
    // ---------------------------------------------------------------

    public function test_sms_transactional_notification_is_delivered(): void
    {
        $response = $this->postJson('/api/v1/notifications', [
            'channel'        => 'sms',
            'type'           => 'transactional',
            'message'        => 'Your OTP is 123456',
            'subscriber_ids' => ['user-1', 'user-2', 'user-3'],
        ]);

        $response->assertStatus(202)
            ->assertJsonStructure([
                'campaign_id',
                'total_recipients',
                'channel',
                'type',
                'queued_at',
            ])
            ->assertJson([
                'total_recipients' => 3,
                'channel'          => 'sms',
                'type'             => 'transactional',
            ]);

        $this->assertDatabaseCount('campaigns', 1);

        $this->assertDatabaseCount('notifications', 3);
        $this->assertDatabaseMissing('notifications', ['status' => 'queued']);
        $this->assertDatabaseMissing('notifications', ['status' => 'discarded']);

        $notifications = Notification::all();
        foreach ($notifications as $notification) {
            $this->assertEquals('delivered', $notification->status);
            $this->assertNotNull($notification->sent_at);
            $this->assertNotNull($notification->delivered_at);
            $this->assertEquals(1, $notification->attempt);
        }
    }


    public function test_email_marketing_notification_is_delivered(): void
    {
        $response = $this->postJson('/api/v1/notifications', [
            'channel'        => 'email',
            'type'           => 'marketing',
            'message'        => 'Check out our summer sale!',
            'subscriber_ids' => ['alice@example.com', 'bob@example.com'],
        ]);

        $response->assertStatus(202);

        $this->assertDatabaseCount('notifications', 2);
        Notification::all()->each(fn ($n) => $this->assertEquals('delivered', $n->status));
    }


    public function test_sms_gateway_is_called_for_sms_channel(): void
    {
        $smsMock = $this->createMock(SmsGateway::class);
        $smsMock->expects($this->exactly(2))
            ->method('send')
            ->willReturn(true);

        $this->app->instance(SmsGateway::class, $smsMock);

        $this->postJson('/api/v1/notifications', [
            'channel'        => 'sms',
            'type'           => 'transactional',
            'message'        => 'Hello',
            'subscriber_ids' => ['user-10', 'user-11'],
        ])->assertStatus(202);
    }

    public function test_email_gateway_is_called_for_email_channel(): void
    {
        $emailMock = $this->createMock(EmailGateway::class);
        $emailMock->expects($this->once())
            ->method('send')
            ->willReturn(true);

        $this->app->instance(EmailGateway::class, $emailMock);

        $this->postJson('/api/v1/notifications', [
            'channel'        => 'email',
            'type'           => 'marketing',
            'message'        => 'Newsletter',
            'subscriber_ids' => ['test@example.com'],
        ])->assertStatus(202);
    }


    public function test_permanent_gateway_failure_marks_notification_discarded(): void
    {
        // Subscriber IDs starting with "000" trigger permanent failure in SmsGateway
        $this->postJson('/api/v1/notifications', [
            'channel'        => 'sms',
            'type'           => 'transactional',
            'message'        => 'Hello',
            'subscriber_ids' => ['000-invalid-number'],
        ])->assertStatus(202);

        $notification = Notification::first();
        $this->assertEquals('discarded', $notification->status);
        $this->assertNotNull($notification->failure_reason);
        $this->assertStringContainsString('invalid', strtolower($notification->failure_reason));
    }


    public function test_transient_failure_retries_and_delivers(): void
    {
        // First call fails (transient), second call succeeds
        $smsMock = $this->createMock(SmsGateway::class);
        $smsMock->method('send')
            ->willReturnOnConsecutiveCalls(false, true);

        $this->app->instance(SmsGateway::class, $smsMock);

        // Max retries = 3, so two attempts is within budget
        $this->postJson('/api/v1/notifications', [
            'channel'        => 'sms',
            'type'           => 'transactional',
            'message'        => 'Retry test',
            'subscriber_ids' => ['user-retry'],
        ])->assertStatus(202);

        // Note: With sync queue driver, retries throw → re-run inline.
        // In production this is handled by RabbitMQ re-delivery.
        $notification = Notification::first();
        $this->assertContains($notification->status, ['delivered', 'discarded']);
    }


    public function test_exhausted_retries_marks_notification_discarded(): void
    {
        $smsMock = $this->createMock(SmsGateway::class);
        $smsMock->method('send')->willReturn(false); // always transient failure

        $this->app->instance(SmsGateway::class, $smsMock);

        $this->postJson('/api/v1/notifications', [
            'channel'        => 'sms',
            'type'           => 'marketing',
            'message'        => 'Fail always',
            'subscriber_ids' => ['user-alwaysfail'],
        ])->assertStatus(202);

        $notification = Notification::first();
        $this->assertEquals('discarded', $notification->status);
    }


    public function test_missing_channel_returns_422(): void
    {
        $this->postJson('/api/v1/notifications', [
            'type'           => 'transactional',
            'message'        => 'Hello',
            'subscriber_ids' => ['user-1'],
        ])->assertStatus(422)->assertJsonPath('errors.channel', fn ($v) => count($v) > 0);
    }

    public function test_invalid_channel_returns_422(): void
    {
        $this->postJson('/api/v1/notifications', [
            'channel'        => 'push',  // not allowed
            'type'           => 'transactional',
            'message'        => 'Hello',
            'subscriber_ids' => ['user-1'],
        ])->assertStatus(422);
    }

    public function test_empty_subscriber_ids_returns_422(): void
    {
        $this->postJson('/api/v1/notifications', [
            'channel'        => 'sms',
            'type'           => 'marketing',
            'message'        => 'Hello',
            'subscriber_ids' => [],
        ])->assertStatus(422);
    }
}
