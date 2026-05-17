<?php

namespace App\Providers;

use App\Jobs\SendNotificationJob;
use App\Services\DeduplicationService;
use App\Services\Gateways\EmailGateway;
use App\Services\Gateways\GatewayFactory;
use App\Services\Gateways\SmsGateway;
use App\Services\NotificationDispatcher;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // DeduplicationService — синглтон, одно соединение с Redis на всё приложение
        $this->app->singleton(DeduplicationService::class, function () {
            return new DeduplicationService(
                ttl: (int) config('notification.dedup_ttl', 86400),
            );
        });

        // Шлюзы — синглтоны
        $this->app->singleton(SmsGateway::class);
        $this->app->singleton(EmailGateway::class);

        $this->app->singleton(GatewayFactory::class, function ($app) {
            return new GatewayFactory(
                smsGateway:   $app->make(SmsGateway::class),
                emailGateway: $app->make(EmailGateway::class),
            );
        });

        $this->app->singleton(NotificationDispatcher::class);
    }

    public function boot(): void
    {
    }
}
