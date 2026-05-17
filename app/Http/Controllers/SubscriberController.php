<?php

namespace App\Http\Controllers;

use App\Models\Notification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Attributes\Middleware;

#[Middleware('api')]
class SubscriberController extends Controller
{
    /**
     * @OA\Get(
     *   path="/subscribers/{subscriberId}/notifications",
     *   operationId="getSubscriberNotifications",
     *   tags={"Subscribers"},
     *   summary="История уведомлений подписчика",
     *   description="Возвращает все уведомления для указанного подписчика, отсортированные по дате создания (новые первыми). Поддерживает фильтрацию по статусу и каналу.",
     *   @OA\Parameter(name="subscriberId", in="path", required=true, @OA\Schema(type="string"), example="user-42"),
     *   @OA\Parameter(name="status", in="query", required=false, @OA\Schema(type="string", enum={"queued","sent","delivered","discarded"})),
     *   @OA\Parameter(name="channel", in="query", required=false, @OA\Schema(type="string", enum={"sms","email"})),
     *   @OA\Parameter(name="per_page", in="query", required=false, @OA\Schema(type="integer", default=20, maximum=100)),
     *   @OA\Response(
     *     response=200,
     *     description="Пагинированный список уведомлений",
     *     @OA\JsonContent(
     *       @OA\Property(property="data", type="array", @OA\Items(ref="#/components/schemas/NotificationResource")),
     *       @OA\Property(property="meta", type="object",
     *         @OA\Property(property="total", type="integer"),
     *         @OA\Property(property="per_page", type="integer"),
     *         @OA\Property(property="current_page", type="integer"),
     *         @OA\Property(property="last_page", type="integer"),
     *       ),
     *     )
     *   ),
     * )
     */
    public function notifications(string $subscriberId, Request $request): JsonResponse
    {
        $request->validate([
            'status'   => ['nullable', 'string', 'in:queued,sent,delivered,discarded'],
            'channel'  => ['nullable', 'string', 'in:sms,email'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = Notification::query()
            ->where('subscriber_id', $subscriberId)
            ->orderBy('created_at', 'desc');

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('channel')) {
            $query->where('channel', $request->input('channel'));
        }

        $perPage   = (int) $request->input('per_page', 20);
        $paginated = $query->paginate($perPage);

        return response()->json([
            'data' => collect($paginated->items())->map(fn ($n) => [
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
            ]),
            'meta' => [
                'total'        => $paginated->total(),
                'per_page'     => $paginated->perPage(),
                'current_page' => $paginated->currentPage(),
                'last_page'    => $paginated->lastPage(),
            ],
        ]);
    }
}
