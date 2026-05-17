<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaigns', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('channel', 10);          // sms | email
            $table->string('type', 20);             // transactional | marketing
            $table->text('message');
            $table->unsignedInteger('total_recipients')->default(0);
            // SHA-256 fingerprint запроса — используется для идемпотентной дедупликации на уровне кампании
            $table->string('idempotency_key', 64)->unique();
            $table->timestamps();

            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaigns');
    }
};
