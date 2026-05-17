<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $channel          sms|email
 * @property string $type             transactional|marketing
 * @property string $message
 * @property int    $total_recipients общее число получателей в кампании
 * @property string $idempotency_key  SHA-256 от (channel+type+message+отсортированные subscriber_ids)
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 */
class Campaign extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'channel',
        'type',
        'message',
        'total_recipients',
        'idempotency_key',
    ];

    protected function casts(): array
    {
        return [
            'total_recipients' => 'integer',
        ];
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(Notification::class);
    }
}
