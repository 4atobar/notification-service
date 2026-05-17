<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string      $id
 * @property string      $campaign_id
 * @property string      $subscriber_id
 * @property string      $channel          sms|email
 * @property string      $type             transactional|marketing
 * @property string      $message
 * @property string      $status           queued|sent|delivered|discarded — текущий статус доставки
 * @property string|null $idempotency_key  ключ идемпотентности для защиты от дублирования
 * @property string|null $failure_reason   причина ошибки при статусе discarded
 * @property int         $attempt          номер текущей попытки отправки
 * @property \Carbon\Carbon|null $sent_at        время передачи шлюзу
 * @property \Carbon\Carbon|null $delivered_at   время подтверждения доставки
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 */
class Notification extends Model
{
    use HasFactory, HasUuids;

    // ---------------------------------------------------------------
    // Константы статусов и типов
    // ---------------------------------------------------------------

    public const STATUS_QUEUED    = 'queued';
    public const STATUS_SENT      = 'sent';
    public const STATUS_DELIVERED = 'delivered';
    public const STATUS_DISCARDED = 'discarded';

    public const TYPE_TRANSACTIONAL = 'transactional';
    public const TYPE_MARKETING     = 'marketing';

    public const CHANNEL_SMS   = 'sms';
    public const CHANNEL_EMAIL = 'email';


    #[\Illuminate\Database\Eloquent\Attributes\Fillable]
    protected $fillable = [
        'id',
        'campaign_id',
        'subscriber_id',
        'channel',
        'type',
        'message',
        'status',
        'idempotency_key',
        'failure_reason',
        'attempt',
        'sent_at',
        'delivered_at',
    ];

    protected function casts(): array
    {
        return [
            'sent_at'      => 'datetime',
            'delivered_at' => 'datetime',
            'attempt'      => 'integer',
        ];
    }

    // ---------------------------------------------------------------
    // Связи
    // ---------------------------------------------------------------

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    // ---------------------------------------------------------------
    // Вспомогательные методы
    // ---------------------------------------------------------------

    public function isTerminal(): bool
    {
        return in_array($this->status, [self::STATUS_DELIVERED, self::STATUS_DISCARDED]);
    }

    public function markSent(): void
    {
        $this->update([
            'status'  => self::STATUS_SENT,
            'sent_at' => now(),
        ]);
    }

    public function markDelivered(): void
    {
        $this->update([
            'status'       => self::STATUS_DELIVERED,
            'delivered_at' => now(),
        ]);
    }

    public function markDiscarded(string $reason): void
    {
        $this->update([
            'status'         => self::STATUS_DISCARDED,
            'failure_reason' => $reason,
        ]);
    }
}
