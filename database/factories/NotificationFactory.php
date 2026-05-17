<?php

namespace Database\Factories;

use App\Models\Campaign;
use App\Models\Notification;
use Illuminate\Database\Eloquent\Factories\Factory;
use Ramsey\Uuid\Uuid;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Notification>
 */
class NotificationFactory extends Factory
{
    protected $model = Notification::class;

    public function definition(): array
    {
        $channel = fake()->randomElement(['sms', 'email']);
        $type    = fake()->randomElement(['transactional', 'marketing']);

        return [
            'campaign_id'     => Campaign::factory(),
            'subscriber_id'   => 'user-' . fake()->numerify('###'),
            'channel'         => $channel,
            'type'            => $type,
            'message'         => fake()->sentence(),
            'status'          => Notification::STATUS_QUEUED,
            'idempotency_key' => hash('sha256', Uuid::uuid4()->toString()),
            'failure_reason'  => null,
            'attempt'         => 0,
            'sent_at'         => null,
            'delivered_at'    => null,
        ];
    }

    public function delivered(): static
    {
        return $this->state(fn () => [
            'status'       => Notification::STATUS_DELIVERED,
            'attempt'      => 1,
            'sent_at'      => now(),
            'delivered_at' => now(),
        ]);
    }

    public function discarded(): static
    {
        return $this->state(fn () => [
            'status'         => Notification::STATUS_DISCARDED,
            'attempt'        => 3,
            'failure_reason' => 'Все попытки retry исчерпаны.',
        ]);
    }

    public function transactional(): static
    {
        return $this->state(fn () => ['type' => Notification::TYPE_TRANSACTIONAL]);
    }

    public function marketing(): static
    {
        return $this->state(fn () => ['type' => Notification::TYPE_MARKETING]);
    }
}
