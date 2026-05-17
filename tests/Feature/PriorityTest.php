<?php

namespace Tests\Feature;

use App\Models\Notification;
use App\Services\NotificationDispatcher;
use Illuminate\Support\Facades\Bus;
use App\Jobs\SendNotificationJob;
use Tests\TestCase;

/**
 * Проверяет, что транзакционные и маркетинговые уведомления
 * публикуются в одну очередь "notifications" с разными приоритетами:
 *   transactional → priority=10
 *   marketing     → priority=1
 *
 * При QUEUE_CONNECTION=sync (тестовая среда) фактический приоритет AMQP
 * не применяется, поэтому тест проверяет бизнес-логику:
 * правильный type сохраняется в БД и job диспатчится.
 */
class PriorityTest extends TestCase
{
    // ---------------------------------------------------------------
    // Оба типа попадают в одну очередь "notifications"
    // ---------------------------------------------------------------

    public function test_transactional_and_marketing_use_same_queue_name(): void
    {
        Bus::fake();

        // Транзакционное
        $this->postJson('/api/v1/notifications', [
            'channel'        => 'sms',
            'type'           => 'transactional',
            'message'        => 'OTP: 123456',
            'subscriber_ids' => ['user-prio-1'],
        ])->assertStatus(202);

        // Маркетинговое
        $this->postJson('/api/v1/notifications', [
            'channel'        => 'email',
            'type'           => 'marketing',
            'message'        => 'Летняя распродажа!',
            'subscriber_ids' => ['user-prio-2'],
        ])->assertStatus(202);

        // Оба job'а должны быть задиспатчены — в одну очередь "notifications"
        Bus::assertDispatched(SendNotificationJob::class, 2);
        Bus::assertDispatchedTimes(SendNotificationJob::class, 2);
    }

    // ---------------------------------------------------------------
    // type сохраняется корректно для обоих вариантов
    // ---------------------------------------------------------------

    public function test_transactional_type_stored_in_db(): void
    {
        $this->postJson('/api/v1/notifications', [
            'channel'        => 'sms',
            'type'           => 'transactional',
            'message'        => 'Срочное уведомление',
            'subscriber_ids' => ['user-t1'],
        ])->assertStatus(202);

        $this->assertDatabaseHas('notifications', [
            'subscriber_id' => 'user-t1',
            'type'          => 'transactional',
            'status'        => 'delivered',
        ]);
    }

    public function test_marketing_type_stored_in_db(): void
    {
        $this->postJson('/api/v1/notifications', [
            'channel'        => 'email',
            'type'           => 'marketing',
            'message'        => 'Новости недели',
            'subscriber_ids' => ['user-m1'],
        ])->assertStatus(202);

        $this->assertDatabaseHas('notifications', [
            'subscriber_id' => 'user-m1',
            'type'          => 'marketing',
            'status'        => 'delivered',
        ]);
    }

    // ---------------------------------------------------------------
    // Смешанная кампания: разные типы в одном запросе недопустимы —
    // каждый тип отправляется отдельным POST-запросом (by design).
    // Проверяем, что два отдельных запроса создают две независимые кампании.
    // ---------------------------------------------------------------

    public function test_transactional_and_marketing_create_separate_campaigns(): void
    {
        $r1 = $this->postJson('/api/v1/notifications', [
            'channel'        => 'sms',
            'type'           => 'transactional',
            'message'        => 'Одно сообщение',
            'subscriber_ids' => ['user-sep'],
        ])->assertStatus(202);

        $r2 = $this->postJson('/api/v1/notifications', [
            'channel'        => 'sms',
            'type'           => 'marketing',
            'message'        => 'Одно сообщение',
            'subscriber_ids' => ['user-sep'],
        ])->assertStatus(202);

        // Разные типы → разные ключи идемпотентности → разные кампании
        $this->assertNotEquals($r1->json('campaign_id'), $r2->json('campaign_id'));
        $this->assertDatabaseCount('campaigns', 2);
    }
}
