<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Notification;
use Tests\TestCase;

/**
 * Тесты для GET /api/v1/notifications/{id}
 * и GET /api/v1/subscribers/{id}/notifications
 */
class NotificationStatusTest extends TestCase
{
    // ---------------------------------------------------------------
    // GET /api/v1/notifications/{id}
    // ---------------------------------------------------------------

    public function test_get_notification_returns_correct_status(): void
    {
        $this->postJson('/api/v1/notifications', [
            'channel'        => 'sms',
            'type'           => 'transactional',
            'message'        => 'Status check',
            'subscriber_ids' => ['user-status'],
        ])->assertStatus(202);

        $notification = Notification::first();

        $this->getJson("/api/v1/notifications/{$notification->id}")
            ->assertStatus(200)
            ->assertJson([
                'id'            => $notification->id,
                'subscriber_id' => 'user-status',
                'channel'       => 'sms',
                'type'          => 'transactional',
                'status'        => 'delivered',
            ])
            ->assertJsonStructure([
                'id', 'campaign_id', 'subscriber_id', 'channel', 'type',
                'message', 'status', 'attempt', 'failure_reason',
                'sent_at', 'delivered_at', 'created_at',
            ]);
    }

    public function test_get_nonexistent_notification_returns_404(): void
    {
        $this->getJson('/api/v1/notifications/00000000-0000-0000-0000-000000000000')
            ->assertStatus(404);
    }

    public function test_delivered_notification_has_timestamps(): void
    {
        $this->postJson('/api/v1/notifications', [
            'channel'        => 'email',
            'type'           => 'marketing',
            'message'        => 'Timestamps test',
            'subscriber_ids' => ['ts@example.com'],
        ]);

        $notification = Notification::first();
        $response     = $this->getJson("/api/v1/notifications/{$notification->id}");

        $response->assertStatus(200);
        $this->assertNotNull($response->json('sent_at'));
        $this->assertNotNull($response->json('delivered_at'));
    }

    public function test_discarded_notification_has_failure_reason(): void
    {
        $this->postJson('/api/v1/notifications', [
            'channel'        => 'sms',
            'type'           => 'transactional',
            'message'        => 'Discarded test',
            'subscriber_ids' => ['000-bad-number'],
        ]);

        $notification = Notification::first();
        $response     = $this->getJson("/api/v1/notifications/{$notification->id}");

        $response->assertStatus(200)
            ->assertJsonPath('status', 'discarded');

        $this->assertNotNull($response->json('failure_reason'));
    }

    // ---------------------------------------------------------------
    // GET /api/v1/subscribers/{id}/notifications
    // ---------------------------------------------------------------

    public function test_subscriber_history_returns_all_notifications(): void
    {
        // Two campaigns for the same subscriber
        $this->postJson('/api/v1/notifications', [
            'channel'        => 'sms',
            'type'           => 'transactional',
            'message'        => 'OTP 1',
            'subscriber_ids' => ['user-history', 'user-other'],
        ]);

        $this->postJson('/api/v1/notifications', [
            'channel'        => 'email',
            'type'           => 'marketing',
            'message'        => 'Newsletter',
            'subscriber_ids' => ['user-history'],
        ]);

        $response = $this->getJson('/api/v1/subscribers/user-history/notifications');

        $response->assertStatus(200)
            ->assertJsonCount(2, 'data')
            ->assertJsonStructure([
                'data' => [
                    '*' => ['id', 'campaign_id', 'subscriber_id', 'channel', 'type', 'status'],
                ],
                'meta' => ['total', 'per_page', 'current_page', 'last_page'],
            ]);

        $this->assertEquals(2, $response->json('meta.total'));
    }

    public function test_subscriber_history_filtered_by_status(): void
    {
        $this->postJson('/api/v1/notifications', [
            'channel'        => 'sms',
            'type'           => 'transactional',
            'message'        => 'Good delivery',
            'subscriber_ids' => ['user-filter'],
        ]);

        $this->postJson('/api/v1/notifications', [
            'channel'        => 'sms',
            'type'           => 'transactional',
            'message'        => 'Bad number',
            'subscriber_ids' => ['000-filter-bad'],
        ]);

        $delivered = $this->getJson('/api/v1/subscribers/user-filter/notifications?status=delivered');
        $delivered->assertStatus(200);
        $this->assertEquals(1, $delivered->json('meta.total'));
        $this->assertEquals('delivered', $delivered->json('data.0.status'));
    }

    public function test_subscriber_history_filtered_by_channel(): void
    {
        $this->postJson('/api/v1/notifications', [
            'channel'        => 'sms',
            'type'           => 'transactional',
            'message'        => 'SMS msg',
            'subscriber_ids' => ['user-chan'],
        ]);

        $this->postJson('/api/v1/notifications', [
            'channel'        => 'email',
            'type'           => 'marketing',
            'message'        => 'Email msg',
            'subscriber_ids' => ['user-chan'],
        ]);

        $smsOnly = $this->getJson('/api/v1/subscribers/user-chan/notifications?channel=sms');
        $smsOnly->assertStatus(200);
        $this->assertEquals(1, $smsOnly->json('meta.total'));
        $this->assertEquals('sms', $smsOnly->json('data.0.channel'));
    }

    public function test_subscriber_with_no_notifications_returns_empty_list(): void
    {
        $response = $this->getJson('/api/v1/subscribers/nobody/notifications');
        $response->assertStatus(200);
        $this->assertEquals(0, $response->json('meta.total'));
        $this->assertCount(0, $response->json('data'));
    }

    public function test_subscriber_history_is_sorted_by_created_at_desc(): void
    {
        $this->postJson('/api/v1/notifications', [
            'channel'        => 'sms',
            'type'           => 'transactional',
            'message'        => 'First',
            'subscriber_ids' => ['user-sort'],
        ]);

        $this->postJson('/api/v1/notifications', [
            'channel'        => 'email',
            'type'           => 'marketing',
            'message'        => 'Second',
            'subscriber_ids' => ['user-sort'],
        ]);

        $response = $this->getJson('/api/v1/subscribers/user-sort/notifications');
        $data     = $response->json('data');

        // Most recent first
        $this->assertGreaterThanOrEqual(
            $data[1]['created_at'],
            $data[0]['created_at']
        );
    }

    public function test_subscriber_history_pagination_works(): void
    {
        foreach (range(1, 5) as $i) {
            $this->postJson('/api/v1/notifications', [
                'channel'        => 'sms',
                'type'           => 'marketing',
                'message'        => "Message {$i}",
                'subscriber_ids' => ['user-page'],
            ]);
        }

        $page1 = $this->getJson('/api/v1/subscribers/user-page/notifications?per_page=2');
        $page1->assertStatus(200);
        $this->assertCount(2, $page1->json('data'));
        $this->assertEquals(5, $page1->json('meta.total'));
        $this->assertEquals(3, $page1->json('meta.last_page'));
    }
}
