<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\KitchenStation;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
use App\Models\Restaurant;
use App\Models\RestaurantSetting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class KitchenWorkflowService
{
    public function __construct(
        private readonly KitchenPriorityService $priorityEngine,
        private readonly KitchenStationService $stationService,
        private readonly SecurityAuditService $audit,
        private readonly OrderNotificationService $notifications,
    ) {}

    /**
     * Builds the bounded, tenant-scoped KDS board payload sorted by server priority and age.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getBoard(Restaurant $restaurant, array $filters = []): array
    {
        $now = CarbonImmutable::now();
        $defaultStation = $this->stationService->ensureDefaultStation($restaurant);
        $stations = $this->stationService->list($restaurant);

        $settings = RestaurantSetting::withoutGlobalScopes()
            ->firstOrCreate(
                ['restaurant_id' => $restaurant->id],
                ['order_prefix' => 'ORD', 'supported_locales' => ['ar', 'fr', 'en']]
            );

        $activeStatuses = [
            OrderStatus::PENDING->value,
            OrderStatus::ACCEPTED->value,
            OrderStatus::PREPARING->value,
            OrderStatus::READY->value,
        ];

        $limit = max(10, min(200, (int) ($filters['limit'] ?? 150)));
        $selectedStationUuid = ! empty($filters['station_uuid']) ? trim((string) $filters['station_uuid']) : null;
        $selectedStation = $selectedStationUuid
            ? $stations->firstWhere('uuid', $selectedStationUuid)
            : null;

        if ($selectedStationUuid && ! $selectedStation) {
            throw ValidationException::withMessages(['station_uuid' => ['Kitchen station does not belong to this restaurant.']]);
        }

        $query = Order::withoutGlobalScopes()
            ->where('restaurant_id', $restaurant->id)
            ->whereIn('status', $activeStatuses)
            ->with([
                'items' => fn ($iq) => $iq->withoutGlobalScopes()->orderBy('id'),
                'items.kitchenStation:id,uuid,code,name,color,icon',
                'table:id,code,name,zone',
            ])
            ->orderByDesc('priority_score')
            ->orderBy('created_at')
            ->limit($limit);

        if (! empty($filters['order_type']) && in_array($filters['order_type'], ['dine_in', 'takeaway', 'pickup'], true)) {
            $query->where('order_type', $filters['order_type']);
        }

        if (! empty($filters['status']) && in_array($filters['status'], $activeStatuses, true)) {
            $query->where('status', $filters['status']);
        }

        if ($selectedStation) {
            $query->whereHas('items', function ($q) use ($restaurant, $selectedStation, $defaultStation): void {
                $q->where('restaurant_id', $restaurant->id)
                    ->where('requires_kitchen', true)
                    ->where(function ($sq) use ($selectedStation, $defaultStation): void {
                        $sq->where('kitchen_station_id', $selectedStation->id);
                        if ($selectedStation->id === $defaultStation->id) {
                            $sq->orWhereNull('kitchen_station_id');
                        }
                    });
            });
        }

        $orders = $query->get();

        $transformed = [];
        $columns = [
            'new' => [],
            'confirmed' => [],
            'preparing' => [],
            'ready' => [],
        ];

        $delayedCount = 0;
        $urgentCount = 0;

        foreach ($orders as $order) {
            $timing = $this->priorityEngine->evaluateOrder($order, $now);

            if (! empty($filters['priority']) && $timing['priority'] !== $filters['priority']) {
                continue;
            }

            $itemsPayload = [];
            $totalKitchenItems = 0;
            $completedKitchenItems = 0;
            $preparingKitchenItems = 0;

            foreach ($order->items as $item) {
                $itemStation = $item->kitchenStation ?? $defaultStation;
                if ($selectedStation) {
                    $matchesStation = $item->kitchen_station_id === $selectedStation->id
                        || ($item->kitchen_station_id === null && $selectedStation->id === $defaultStation->id);
                    if (! $matchesStation) {
                        continue;
                    }
                }

                if ($item->requires_kitchen) {
                    $totalKitchenItems++;
                    if ($item->kitchen_status === 'completed') {
                        $completedKitchenItems++;
                    } elseif ($item->kitchen_status === 'preparing') {
                        $preparingKitchenItems++;
                    }
                }

                $itemDurationSeconds = $item->prep_duration_seconds;
                if ($itemDurationSeconds === null && $item->started_at) {
                    $itemDurationSeconds = max(0, (int) CarbonImmutable::instance($item->started_at)->diffInSeconds($now, false));
                }

                $itemsPayload[] = [
                    'id' => $item->id,
                    'product_name' => $item->product_name_snapshot,
                    'variation_name' => $item->variation_name_snapshot,
                    'quantity' => (int) $item->quantity,
                    'extras' => $item->extras_snapshot ?? [],
                    'notes' => $item->notes,
                    'kitchen_status' => $item->kitchen_status ?: 'pending',
                    'requires_kitchen' => (bool) $item->requires_kitchen,
                    'station' => [
                        'uuid' => $itemStation->uuid,
                        'code' => $itemStation->code,
                        'name' => $item->station_name_snapshot ?? $itemStation->name,
                        'color' => $itemStation->color,
                        'icon' => $itemStation->icon,
                    ],
                    'started_at' => $item->started_at?->toIso8601String(),
                    'completed_at' => $item->completed_at?->toIso8601String(),
                    'prep_duration_seconds' => $itemDurationSeconds,
                ];
            }

            if ($itemsPayload === []) {
                continue;
            }

            if ($timing['is_delayed']) {
                $delayedCount++;
            }
            if ($timing['priority'] === 'urgent') {
                $urgentCount++;
            }

            $card = [
                'uuid' => $order->uuid,
                'order_number' => $order->order_number,
                'order_type' => $order->order_type->value,
                'status' => $order->status->value,
                'column' => $order->status->kdsColumn(),
                'priority' => $timing['priority'],
                'priority_score' => $timing['priority_score'],
                'priority_reason' => $timing['priority_reason'],
                'table_label' => $order->table_label_snapshot,
                'table_zone' => $order->table?->zone,
                'customer_name' => $order->customer_name,
                'customer_notes' => $order->customer_notes,
                'kitchen_notes' => $order->kitchen_notes,
                'estimated_prep_minutes' => $timing['expected_prep_minutes'],
                'elapsed_waiting_seconds' => $timing['elapsed_waiting_seconds'],
                'prep_elapsed_seconds' => $timing['prep_elapsed_seconds'],
                'delay_minutes' => $timing['delay_minutes'],
                'is_delayed' => $timing['is_delayed'],
                'created_at' => $order->created_at?->toIso8601String(),
                'kitchen_received_at' => ($order->kitchen_received_at ?? $order->created_at)?->toIso8601String(),
                'accepted_at' => $order->accepted_at?->toIso8601String(),
                'preparing_at' => $order->preparing_at?->toIso8601String(),
                'ready_at' => $order->ready_at?->toIso8601String(),
                'kds_updated_at' => ($order->kds_updated_at ?? $order->updated_at)?->toIso8601String(),
                'items_progress' => [
                    'total' => $totalKitchenItems,
                    'completed' => $completedKitchenItems,
                    'preparing' => $preparingKitchenItems,
                    'all_completed' => $totalKitchenItems === 0 || $completedKitchenItems >= $totalKitchenItems,
                ],
                'items' => $itemsPayload,
            ];

            $transformed[] = $card;
            $colKey = $card['column'];
            if (isset($columns[$colKey])) {
                $columns[$colKey][] = $card;
            }
        }

        // Guarantee server-authoritative ordering per column: highest priority_score first, oldest created_at first
        foreach ($columns as $key => $list) {
            usort($list, function (array $a, array $b): int {
                if ($a['priority_score'] !== $b['priority_score']) {
                    return $b['priority_score'] <=> $a['priority_score'];
                }

                return strcmp((string) $a['created_at'], (string) $b['created_at']);
            });
            $columns[$key] = $list;
        }

        $versionSource = array_map(fn (array $o) => [
            $o['uuid'],
            $o['status'],
            $o['priority'],
            $o['is_delayed'],
            $o['kds_updated_at'],
            $o['items_progress']['completed'],
            $o['items_progress']['preparing'],
        ], $transformed);

        $boardVersion = sha1(json_encode($versionSource) ?: '');

        return [
            'board_version' => $boardVersion,
            'server_now' => $now->toIso8601String(),
            'transport' => [
                'driver' => (string) config('restaurant_os.realtime.kds_driver', 'polling'),
                'poll_interval_seconds' => max(2, min(60, (int) ($settings->kds_auto_refresh_seconds ?: 5))),
                'sound_enabled' => (bool) $settings->kds_sound_enabled,
                'sound_profile' => (string) ($settings->kds_sound_profile ?: 'chime_standard'),
            ],
            'statistics' => [
                'active_total' => count($transformed),
                'new_count' => count($columns['new']),
                'confirmed_count' => count($columns['confirmed']),
                'preparing_count' => count($columns['preparing']),
                'ready_count' => count($columns['ready']),
                'delayed_count' => $delayedCount,
                'urgent_count' => $urgentCount,
            ],
            'stations' => $stations->map(fn (KitchenStation $s) => [
                'uuid' => $s->uuid,
                'code' => $s->code,
                'name' => $s->name,
                'color' => $s->color,
                'icon' => $s->icon,
                'is_default' => (bool) $s->is_default,
                'is_active' => (bool) $s->is_active,
                'categories_count' => (int) ($s->categories_count ?? 0),
                'products_count' => (int) ($s->products_count ?? 0),
            ])->values(),
            'columns' => $columns,
        ];
    }

    /**
     * Computes aggregated KDS and station-level preparation metrics using indexed SQL queries.
     *
     * @return array<string, mixed>
     */
    public function getMetrics(Restaurant $restaurant): array
    {
        $now = CarbonImmutable::now();
        $todayStart = $now->startOfDay();
        $defaultStation = $this->stationService->ensureDefaultStation($restaurant);
        $stations = $this->stationService->list($restaurant);

        $statusCounts = Order::withoutGlobalScopes()
            ->where('restaurant_id', $restaurant->id)
            ->whereIn('status', [
                OrderStatus::PENDING->value,
                OrderStatus::ACCEPTED->value,
                OrderStatus::PREPARING->value,
                OrderStatus::READY->value,
                OrderStatus::COMPLETED->value,
            ])
            ->where(function ($q) use ($todayStart): void {
                $q->where('created_at', '>=', $todayStart)
                    ->orWhereIn('status', [
                        OrderStatus::PENDING->value,
                        OrderStatus::ACCEPTED->value,
                        OrderStatus::PREPARING->value,
                        OrderStatus::READY->value,
                    ]);
            })
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->all();

        $avgItemPrepSeconds = (int) round((float) OrderItem::withoutGlobalScopes()
            ->where('restaurant_id', $restaurant->id)
            ->where('kitchen_status', 'completed')
            ->whereNotNull('prep_duration_seconds')
            ->where('completed_at', '>=', $todayStart)
            ->avg('prep_duration_seconds'));

        $stationStatsRows = OrderItem::withoutGlobalScopes()
            ->where('restaurant_id', $restaurant->id)
            ->where('requires_kitchen', true)
            ->where(function ($q) use ($todayStart): void {
                $q->whereIn('kitchen_status', ['pending', 'preparing'])
                    ->orWhere('completed_at', '>=', $todayStart);
            })
            ->selectRaw("
                kitchen_station_id,
                SUM(CASE WHEN kitchen_status = 'pending' THEN 1 ELSE 0 END) as pending_items,
                SUM(CASE WHEN kitchen_status = 'preparing' THEN 1 ELSE 0 END) as preparing_items,
                SUM(CASE WHEN kitchen_status = 'completed' THEN 1 ELSE 0 END) as completed_today,
                AVG(CASE WHEN kitchen_status = 'completed' THEN prep_duration_seconds ELSE NULL END) as avg_prep_seconds
            ")
            ->groupBy('kitchen_station_id')
            ->get()
            ->keyBy(fn ($r) => (int) ($r->kitchen_station_id ?? 0));

        $perStation = $stations->map(function (KitchenStation $st) use ($stationStatsRows, $defaultStation) {
            $row = $stationStatsRows->get($st->id);
            $unassigned = $st->id === $defaultStation->id ? $stationStatsRows->get(0) : null;

            $pending = (int) ($row?->pending_items ?? 0) + (int) ($unassigned?->pending_items ?? 0);
            $preparing = (int) ($row?->preparing_items ?? 0) + (int) ($unassigned?->preparing_items ?? 0);
            $completed = (int) ($row?->completed_today ?? 0) + (int) ($unassigned?->completed_today ?? 0);
            $avgSec = (int) round((float) ($row?->avg_prep_seconds ?? $unassigned?->avg_prep_seconds ?? 0));

            return [
                'station_uuid' => $st->uuid,
                'code' => $st->code,
                'name' => $st->name,
                'pending_items' => $pending,
                'preparing_items' => $preparing,
                'completed_today' => $completed,
                'avg_prep_seconds' => $avgSec,
            ];
        })->values();

        return [
            'generated_at' => $now->toIso8601String(),
            'orders_by_status' => [
                'new' => (int) ($statusCounts[OrderStatus::PENDING->value] ?? 0),
                'confirmed' => (int) ($statusCounts[OrderStatus::ACCEPTED->value] ?? 0),
                'preparing' => (int) ($statusCounts[OrderStatus::PREPARING->value] ?? 0),
                'ready' => (int) ($statusCounts[OrderStatus::READY->value] ?? 0),
                'completed_today' => (int) ($statusCounts[OrderStatus::COMPLETED->value] ?? 0),
            ],
            'avg_item_prep_seconds' => $avgItemPrepSeconds,
            'stations' => $perStation,
        ];
    }

    public function confirmOrder(Order $order, User $actor, ?string $note, Request $request): Order
    {
        return $this->transitionOrder($order, OrderStatus::ACCEPTED, $actor, $note, null, false, $request);
    }

    public function startOrder(Order $order, User $actor, ?string $note, Request $request): Order
    {
        return $this->transitionOrder($order, OrderStatus::PREPARING, $actor, $note, null, false, $request);
    }

    public function markOrderReady(
        Order $order,
        User $actor,
        bool $overrideIncomplete,
        ?string $note,
        Request $request
    ): Order {
        return $this->transitionOrder($order, OrderStatus::READY, $actor, $note, null, $overrideIncomplete, $request);
    }

    public function deliverOrder(Order $order, User $actor, ?string $note, Request $request): Order
    {
        return $this->transitionOrder($order, OrderStatus::COMPLETED, $actor, $note, null, false, $request);
    }

    public function cancelOrder(Order $order, User $actor, string $reason, Request $request): Order
    {
        return $this->transitionOrder($order, OrderStatus::CANCELLED, $actor, $reason, $reason, false, $request);
    }

    public function startItem(OrderItem $item, User $actor, Request $request): OrderItem
    {
        return DB::transaction(function () use ($item, $actor, $request) {
            /** @var OrderItem $lockedItem */
            $lockedItem = OrderItem::withoutGlobalScopes()
                ->where('restaurant_id', $item->restaurant_id)
                ->lockForUpdate()
                ->findOrFail($item->id);

            /** @var Order $order */
            $order = Order::withoutGlobalScopes()
                ->where('restaurant_id', $lockedItem->restaurant_id)
                ->lockForUpdate()
                ->findOrFail($lockedItem->order_id);

            if ($order->status->isTerminal()) {
                throw ValidationException::withMessages(['order' => ['Cannot start items on a completed or cancelled order.']]);
            }

            if ($lockedItem->kitchen_status === 'completed') {
                throw ValidationException::withMessages(['item' => ['Completed items must be explicitly reopened before restarting.']]);
            }

            $now = CarbonImmutable::now();
            if ($lockedItem->kitchen_status === 'pending') {
                $lockedItem->forceFill([
                    'kitchen_status' => 'preparing',
                    'started_at' => $lockedItem->started_at ?? $now,
                    'started_by' => $lockedItem->started_by ?? $actor->id,
                ])->save();
            }

            // Advance parent order into PREPARING when first kitchen item begins without resetting existing timers
            if (in_array($order->status, [OrderStatus::PENDING, OrderStatus::ACCEPTED], true)) {
                $fromStatus = $order->status;
                $order->forceFill([
                    'status' => OrderStatus::PREPARING,
                    'accepted_at' => $order->accepted_at ?? $now,
                    'preparing_at' => $order->preparing_at ?? $now,
                    'kds_updated_at' => $now,
                    'handled_by' => $actor->id,
                ])->save();

                OrderStatusHistory::create([
                    'restaurant_id' => $order->restaurant_id,
                    'order_id' => $order->id,
                    'from_status' => $fromStatus->value,
                    'to_status' => OrderStatus::PREPARING->value,
                    'changed_by' => $actor->id,
                    'actor_type' => 'kds',
                    'note' => 'Preparation started at item level',
                    'changed_at' => $now,
                ]);
            } else {
                $order->forceFill(['kds_updated_at' => $now])->save();
            }

            $this->priorityEngine->syncOrderMetrics($order, $now);

            $this->audit->recordAudit(
                'kitchen.item_started',
                'restaurant_user',
                $actor,
                $order->restaurant_id,
                OrderItem::class,
                $lockedItem->id,
                null,
                ['order_id' => $order->id, 'kitchen_status' => 'preparing'],
                $request
            );

            return $lockedItem->fresh(['kitchenStation']);
        });
    }

    public function completeItem(OrderItem $item, User $actor, Request $request): OrderItem
    {
        return DB::transaction(function () use ($item, $actor, $request) {
            /** @var OrderItem $lockedItem */
            $lockedItem = OrderItem::withoutGlobalScopes()
                ->where('restaurant_id', $item->restaurant_id)
                ->lockForUpdate()
                ->findOrFail($item->id);

            /** @var Order $order */
            $order = Order::withoutGlobalScopes()
                ->where('restaurant_id', $lockedItem->restaurant_id)
                ->lockForUpdate()
                ->findOrFail($lockedItem->order_id);

            if ($order->status->isTerminal()) {
                throw ValidationException::withMessages(['order' => ['Cannot complete items on a completed or cancelled order.']]);
            }

            // Prevent duplicate completion requests from altering timestamps or corrupting history
            if ($lockedItem->kitchen_status === 'completed') {
                throw ValidationException::withMessages(['item' => ['This order item has already been completed.']]);
            }

            $now = CarbonImmutable::now();
            $startedAt = $lockedItem->started_at
                ? CarbonImmutable::instance($lockedItem->started_at)
                : ($order->preparing_at ? CarbonImmutable::instance($order->preparing_at) : $now);

            $durationSeconds = max(1, (int) $startedAt->diffInSeconds($now, false));

            $lockedItem->forceFill([
                'kitchen_status' => 'completed',
                'started_at' => $lockedItem->started_at ?? $startedAt,
                'started_by' => $lockedItem->started_by ?? $actor->id,
                'completed_at' => $now,
                'completed_by' => $actor->id,
                'prep_duration_seconds' => $durationSeconds,
            ])->save();

            // Do NOT auto-transition parent order to READY when item finishes; touch KDS sync timestamp only
            $order->forceFill(['kds_updated_at' => $now])->save();

            $this->audit->recordAudit(
                'kitchen.item_completed',
                'restaurant_user',
                $actor,
                $order->restaurant_id,
                OrderItem::class,
                $lockedItem->id,
                null,
                ['order_id' => $order->id, 'prep_duration_seconds' => $durationSeconds],
                $request
            );

            return $lockedItem->fresh(['kitchenStation']);
        });
    }

    public function reopenItem(OrderItem $item, User $actor, ?string $reason, Request $request): OrderItem
    {
        return DB::transaction(function () use ($item, $actor, $reason, $request) {
            /** @var OrderItem $lockedItem */
            $lockedItem = OrderItem::withoutGlobalScopes()
                ->where('restaurant_id', $item->restaurant_id)
                ->lockForUpdate()
                ->findOrFail($item->id);

            /** @var Order $order */
            $order = Order::withoutGlobalScopes()
                ->where('restaurant_id', $lockedItem->restaurant_id)
                ->lockForUpdate()
                ->findOrFail($lockedItem->order_id);

            if ($order->status->isTerminal()) {
                throw ValidationException::withMessages(['order' => ['Cannot reopen items on a finished or cancelled order.']]);
            }

            if ($lockedItem->kitchen_status !== 'completed') {
                throw ValidationException::withMessages(['item' => ['Only completed items can be reopened.']]);
            }

            $now = CarbonImmutable::now();

            $lockedItem->forceFill([
                'kitchen_status' => 'preparing',
                'completed_at' => null,
                'completed_by' => null,
                'prep_duration_seconds' => null,
            ])->save();

            if ($order->status === OrderStatus::READY) {
                $order->forceFill([
                    'status' => OrderStatus::PREPARING,
                    'ready_at' => null,
                    'kds_updated_at' => $now,
                    'handled_by' => $actor->id,
                ])->save();

                OrderStatusHistory::create([
                    'restaurant_id' => $order->restaurant_id,
                    'order_id' => $order->id,
                    'from_status' => OrderStatus::READY->value,
                    'to_status' => OrderStatus::PREPARING->value,
                    'changed_by' => $actor->id,
                    'actor_type' => 'kds',
                    'note' => $reason ?: 'Returned to preparation after item reopen',
                    'changed_at' => $now,
                ]);
            } else {
                $order->forceFill(['kds_updated_at' => $now])->save();
            }

            $this->audit->recordAudit(
                'kitchen.item_reopened',
                'restaurant_user',
                $actor,
                $order->restaurant_id,
                OrderItem::class,
                $lockedItem->id,
                ['kitchen_status' => 'completed'],
                ['kitchen_status' => 'preparing', 'reason' => $reason],
                $request
            );

            return $lockedItem->fresh(['kitchenStation']);
        });
    }

    private function transitionOrder(
        Order $order,
        OrderStatus $nextStatus,
        User $actor,
        ?string $note,
        ?string $cancelReason,
        bool $overrideIncomplete,
        Request $request
    ): Order {
        return DB::transaction(function () use ($order, $nextStatus, $actor, $note, $cancelReason, $overrideIncomplete, $request) {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::withoutGlobalScopes()
                ->where('restaurant_id', $order->restaurant_id)
                ->lockForUpdate()
                ->findOrFail($order->id);

            $currentStatus = $lockedOrder->status;

            if ($currentStatus === $nextStatus) {
                throw ValidationException::withMessages(['status' => ["Order is already in [{$nextStatus->value}] state."]]);
            }

            if (! $currentStatus->canTransitionTo($nextStatus)) {
                throw ValidationException::withMessages([
                    'status' => ["Invalid KDS order transition from [{$currentStatus->value}] to [{$nextStatus->value}]."],
                ]);
            }

            if ($nextStatus === OrderStatus::READY) {
                $incompleteCount = OrderItem::withoutGlobalScopes()
                    ->where('order_id', $lockedOrder->id)
                    ->where('requires_kitchen', true)
                    ->where('kitchen_status', '!=', 'completed')
                    ->count();

                if ($incompleteCount > 0) {
                    $canOverride = $overrideIncomplete && $actor->hasRestaurantPermission($lockedOrder->restaurant_id, 'kitchen.manage');

                    if (! $canOverride) {
                        throw ValidationException::withMessages([
                            'items' => ["Cannot mark order ready until all {$incompleteCount} kitchen item(s) are completed."],
                        ]);
                    }
                }
            }

            $now = CarbonImmutable::now();
            $updates = [
                'status' => $nextStatus,
                'kds_updated_at' => $now,
                'handled_by' => $actor->id,
            ];

            if ($nextStatus === OrderStatus::ACCEPTED) {
                $updates['accepted_at'] = $lockedOrder->accepted_at ?? $now;
            } elseif ($nextStatus === OrderStatus::PREPARING) {
                $updates['accepted_at'] = $lockedOrder->accepted_at ?? $now;
                $updates['preparing_at'] = $lockedOrder->preparing_at ?? $now;
            } elseif ($nextStatus === OrderStatus::READY) {
                $updates['accepted_at'] = $lockedOrder->accepted_at ?? $now;
                $updates['preparing_at'] = $lockedOrder->preparing_at ?? $now;
                $updates['ready_at'] = $lockedOrder->ready_at ?? $now;
            } elseif ($nextStatus === OrderStatus::COMPLETED) {
                $updates['completed_at'] = $lockedOrder->completed_at ?? $now;
            } elseif ($nextStatus === OrderStatus::CANCELLED) {
                $updates['cancelled_at'] = $now;
                $updates['rejection_reason'] = mb_substr(trim(strip_tags((string) $cancelReason)), 0, 250);
            }

            $lockedOrder->forceFill($updates)->save();

            // When starting prep on an order whose items are still untouched, initialize their timers once
            if ($nextStatus === OrderStatus::PREPARING) {
                OrderItem::withoutGlobalScopes()
                    ->where('order_id', $lockedOrder->id)
                    ->where('requires_kitchen', true)
                    ->where('kitchen_status', 'pending')
                    ->update([
                        'kitchen_status' => 'preparing',
                        'started_at' => $now,
                        'started_by' => $actor->id,
                    ]);
            }

            if ($nextStatus === OrderStatus::READY && $overrideIncomplete) {
                OrderItem::withoutGlobalScopes()
                    ->where('order_id', $lockedOrder->id)
                    ->where('requires_kitchen', true)
                    ->where('kitchen_status', '!=', 'completed')
                    ->update([
                        'kitchen_status' => 'completed',
                        'completed_at' => $now,
                        'completed_by' => $actor->id,
                    ]);
            }

            $this->priorityEngine->syncOrderMetrics($lockedOrder, $now);

            OrderStatusHistory::create([
                'restaurant_id' => $lockedOrder->restaurant_id,
                'order_id' => $lockedOrder->id,
                'from_status' => $currentStatus->value,
                'to_status' => $nextStatus->value,
                'changed_by' => $actor->id,
                'actor_type' => 'kds',
                'note' => $note ? mb_substr(trim(strip_tags($note)), 0, 500) : ($overrideIncomplete ? 'Manager forced ready override' : null),
                'changed_at' => $now,
            ]);

            $this->audit->recordAudit(
                'kitchen.order_status_changed',
                'restaurant_user',
                $actor,
                $lockedOrder->restaurant_id,
                Order::class,
                $lockedOrder->id,
                ['status' => $currentStatus->value],
                ['status' => $nextStatus->value, 'override_incomplete' => $overrideIncomplete],
                $request
            );

            $this->notifications->notifyOrderStatusChanged($lockedOrder, $currentStatus, $nextStatus);

            return $lockedOrder->fresh(['items.kitchenStation', 'statusHistory', 'table']);
        });
    }
}
