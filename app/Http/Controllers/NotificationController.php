<?php

namespace App\Http\Controllers;

use App\Http\Requests\SendNotificationRequest;
use App\Models\Notification;
use App\Services\NotificationDispatcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Attributes\Middleware;

/**
 * @OA\Info(
 *   title="Notification Service API",
 *   version="1.0.0",
 *   description="Массовая и транзакционная рассылка уведомлений с приоритетной очередью, дедупликацией и отслеживанием статуса."
 * )
 * @OA\Server(url="/api/v1", description="V1 API")
 *
 * @OA\Tag(name="Notifications", description="Отправка и отслеживание уведомлений")
 * @OA\Tag(name="Subscribers", description="История доставки по подписчику")
 */

#[Middleware('api')]
class NotificationController extends Controller
{
    public function __construct(
        private readonly NotificationDispatcher $dispatcher,
    ) {}

    // ---------------------------------------------------------------

    /**
     * @OA\Post(
     *   path="/notifications",
     *   operationId="sendNotification",
     *   tags={"Notifications"},
     *   summary="Запустить массовую рассылку",
     *   description="Принимает канал, тип, текст сообщения и список subscriber_ids. Транзакционные сообщения попадают в высокоприоритетную очередь и обгоняют маркетинговые. Запрос идемпотентен: повторный вызов с тем же телом возвращает исходную кампанию без повторной постановки в очередь.",
     *   @OA\RequestBody(
     *     required=true,
     *     @OA\JsonContent(ref="#/components/schemas/SendNotificationRequest")
     *   ),
     *   @OA\Response(
     *     response=202,
     *     description="Кампания принята и поставлена в очередь",
     *     @OA\JsonContent(
     *       @OA\Property(property="campaign_id", type="string", format="uuid"),
     *       @OA\Property(property="total_recipients", type="integer", example=3),
     *       @OA\Property(property="channel", type="string", example="sms"),
     *       @OA\Property(property="type", type="string", example="transactional"),
     *       @OA\Property(property="queued_at", type="string", format="date-time"),
     *     )
     *   ),
     *   @OA\Response(response=422, description="Ошибка валидации"),
     * )
     */
    public function send(SendNotificationRequest $request): JsonResponse
    {
        $campaign = $this->dispatcher->dispatch(
            channel:       $request->input('channel'),
            type:          $request->input('type'),
            message:       $request->input('message'),
            subscriberIds: $request->input('subscriber_ids'),
        );

        return response()->json([
            'campaign_id'      => $campaign->id,
            'total_recipients' => $campaign->total_recipients,
            'channel'          => $campaign->channel,
            'type'             => $campaign->type,
            'queued_at'        => $campaign->created_at->toIso8601String(),
        ], 202);
    }

    // ---------------------------------------------------------------

    /**
     * @OA\Get(
     *   path="/notifications/{id}",
     *   operationId="getNotification",
     *   tags={"Notifications"},
     *   summary="Получить статус уведомления",
     *   @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="string", format="uuid")),
     *   @OA\Response(
     *     response=200,
     *     description="Детали уведомления",
     *     @OA\JsonContent(ref="#/components/schemas/NotificationResource")
     *   ),
     *   @OA\Response(response=404, description="Не найдено"),
     * )
     *
     * @OA\Schema(
     *   schema="NotificationResource",
     *   @OA\Property(property="id", type="string", format="uuid"),
     *   @OA\Property(property="campaign_id", type="string", format="uuid"),
     *   @OA\Property(property="subscriber_id", type="string"),
     *   @OA\Property(property="channel", type="string"),
     *   @OA\Property(property="type", type="string"),
     *   @OA\Property(property="status", type="string", enum={"queued","sent","delivered","discarded"}),
     *   @OA\Property(property="attempt", type="integer"),
     *   @OA\Property(property="failure_reason", type="string", nullable=true),
     *   @OA\Property(property="sent_at", type="string", format="date-time", nullable=true),
     *   @OA\Property(property="delivered_at", type="string", format="date-time", nullable=true),
     *   @OA\Property(property="created_at", type="string", format="date-time"),
     * )
     */
    public function show(string $id): JsonResponse
    {
        $notification = Notification::findOrFail($id);

        return response()->json($this->formatNotification($notification));
    }

    // ---------------------------------------------------------------

    private function formatNotification(Notification $n): array
    {
        return [
            'id'             => $n->id,
            'campaign_id'    => $n->campaign_id,
            'subscriber_id'  => $n->subscriber_id,
            'channel'        => $n->channel,
            'type'           => $n->type,
            'message'        => $n->message,
            'status'         => $n->status,
            'attempt'        => $n->attempt,
            'failure_reason' => $n->failure_reason,
            'sent_at'        => $n->sent_at?->toIso8601String(),
            'delivered_at'   => $n->delivered_at?->toIso8601String(),
            'created_at'     => $n->created_at->toIso8601String(),
        ];
    }
}
