<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('campaign_id')->constrained()->cascadeOnDelete();

            // Внешний идентификатор подписчика (из вызывающего сервиса)
            $table->string('subscriber_id');

            $table->string('channel', 10);   // sms | email
            $table->string('type', 20);      // transactional | marketing
            $table->text('message');

            $table->string('status', 20)->default('queued');
            // Статус: queued | sent | delivered | discarded

            // Ключ идемпотентности на уровне уведомления: SHA-256(campaign_id + subscriber_id)
            // Хранится в Redis для быстрой дедупликации; также сохраняется здесь для аудита
            $table->string('idempotency_key', 64)->unique();

            $table->text('failure_reason')->nullable();
            $table->unsignedTinyInteger('attempt')->default(0);

            $table->timestamp('sent_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();

            $table->index('subscriber_id');
            $table->index('status');
            $table->index('campaign_id');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};
