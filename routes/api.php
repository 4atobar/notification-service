<?php

use App\Http\Controllers\NotificationController;
use App\Http\Controllers\SubscriberController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes — Notification Service v1
|--------------------------------------------------------------------------
|
*/

Route::prefix('v1')->group(function () {

    // POST /api/v1/notifications
    // Запустить массовую рассылку (транзакционную или маркетинговую).
    // Запрос идемпотентен: повторный вызов с тем же телом возвращает существующую кампанию.
    Route::post('/notifications', [NotificationController::class, 'send']);

    // GET /api/v1/notifications/{id}
    // Получить текущий статус и метаданные одного уведомления.
    Route::get('/notifications/{id}', [NotificationController::class, 'show']);

    // GET /api/v1/subscribers/{subscriberId}/notifications
    // История всех уведомлений по конкретному подписчику (с пагинацией и фильтрами).
    Route::get('/subscribers/{subscriberId}/notifications', [SubscriberController::class, 'notifications']);
});
