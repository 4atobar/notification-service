<?php

namespace Database\Factories;

use App\Models\Campaign;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Campaign>
 */
class CampaignFactory extends Factory
{
    protected $model = Campaign::class;

    public function definition(): array
    {
        $channel = fake()->randomElement(['sms', 'email']);
        $type    = fake()->randomElement(['transactional', 'marketing']);
        $message = fake()->sentence();
        $ids     = ['user-' . fake()->numerify('###'), 'user-' . fake()->numerify('###')];
        sort($ids);

        return [
            'channel'          => $channel,
            'type'             => $type,
            'message'          => $message,
            'total_recipients' => count($ids),
            'idempotency_key'  => hash('sha256', implode('|', [$channel, $type, $message, implode(',', $ids)])),
        ];
    }
}
