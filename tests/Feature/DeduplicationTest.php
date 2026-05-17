<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Notification;
use Tests\TestCase;

/**
 * Проверяет соблюдение семантики exactly-once:
 * - Повторные запросы с одинаковой кампанией создают только одну кампанию и один набор уведомлений.
 * - Дедупликация на уровне воркера через Redis предотвращает повторную доставку при повторной постановке job'а в очередь.
 */
class DeduplicationTest extends TestCase
{
    private array $payload = [
        'channel'        => 'sms',
        'type'           => 'transactional',
        'message'        => 'Your OTP is 999888',
        'subscriber_ids' => ['user-a', 'user-b'],
    ];

    // ---------------------------------------------------------------
    // Campaign-level deduplication (HTTP layer)
    // ---------------------------------------------------------------

    public function test_identical_requests_create_only_one_campaign(): void
    {
        $this->postJson('/api/v1/notifications', $this->payload)->assertStatus(202);
        $this->postJson('/api/v1/notifications', $this->payload)->assertStatus(202);
        $this->postJson('/api/v1/notifications', $this->payload)->assertStatus(202);

        // Only one campaign must exist regardless of how many times the request was sent
        $this->assertDatabaseCount('campaigns', 1);
    }

    public function test_identical_requests_do_not_create_duplicate_notifications(): void
    {
        $this->postJson('/api/v1/notifications', $this->payload)->assertStatus(202);
        $this->postJson('/api/v1/notifications', $this->payload)->assertStatus(202);

        // 2 subscribers × 1 campaign = 2 notification rows (not 4)
        $this->assertDatabaseCount('notifications', 2);
    }

    public function test_identical_requests_return_same_campaign_id(): void
    {
        $r1 = $this->postJson('/api/v1/notifications', $this->payload)->assertStatus(202);
        $r2 = $this->postJson('/api/v1/notifications', $this->payload)->assertStatus(202);

        $this->assertEquals($r1->json('campaign_id'), $r2->json('campaign_id'));
    }

    public function test_subscriber_order_does_not_affect_campaign_key(): void
    {
        $payload1 = array_merge($this->payload, ['subscriber_ids' => ['user-a', 'user-b']]);
        $payload2 = array_merge($this->payload, ['subscriber_ids' => ['user-b', 'user-a']]);

        $r1 = $this->postJson('/api/v1/notifications', $payload1)->assertStatus(202);
        $r2 = $this->postJson('/api/v1/notifications', $payload2)->assertStatus(202);

        $this->assertEquals($r1->json('campaign_id'), $r2->json('campaign_id'));
        $this->assertDatabaseCount('campaigns', 1);
    }

    public function test_different_message_creates_separate_campaign(): void
    {
        $this->postJson('/api/v1/notifications', $this->payload)->assertStatus(202);

        $different = array_merge($this->payload, ['message' => 'Your OTP is 111222']);
        $this->postJson('/api/v1/notifications', $different)->assertStatus(202);

        $this->assertDatabaseCount('campaigns', 2);
        $this->assertDatabaseCount('notifications', 4); // 2 per campaign
    }

    public function test_different_channel_creates_separate_campaign(): void
    {
        $this->postJson('/api/v1/notifications', $this->payload)->assertStatus(202);

        $different = array_merge($this->payload, ['channel' => 'email']);
        $this->postJson('/api/v1/notifications', $different)->assertStatus(202);

        $this->assertDatabaseCount('campaigns', 2);
    }

    // ---------------------------------------------------------------
    // Worker-level deduplication (Redis lock)
    // ---------------------------------------------------------------

    public function test_worker_dedup_prevents_double_delivery_if_job_requeued(): void
    {
        // Send once — job runs synchronously, Redis lock is set, notification delivered
        $this->postJson('/api/v1/notifications', [
            'channel'        => 'sms',
            'type'           => 'transactional',
            'message'        => 'Double delivery test',
            'subscriber_ids' => ['user-dedup'],
        ])->assertStatus(202);

        $notification = Notification::first();
        $this->assertEquals('delivered', $notification->status);

        $initialUpdatedAt = $notification->updated_at;

        \App\Jobs\SendNotificationJob::dispatchSync($notification->id);

        $notification->refresh();
        $this->assertEquals('delivered', $notification->status);
        $this->assertEquals(
            $initialUpdatedAt->toIso8601String(),
            $notification->updated_at->toIso8601String()
        );
    }
}
