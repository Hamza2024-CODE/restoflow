<?php

namespace App\Http\Controllers\Api\V1\Restaurant;

use App\Http\Controllers\Controller;
use App\Models\KitchenStation;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\KitchenStationService;
use App\Services\KitchenWorkflowService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class KitchenController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly KitchenWorkflowService $workflow,
        private readonly KitchenStationService $stations,
    ) {}

    public function board(Request $request): JsonResponse
    {
        Gate::authorize('viewKitchen', Order::class);

        $validated = $request->validate([
            'station_uuid' => ['nullable', 'string', 'max:64'],
            'order_type' => ['nullable', Rule::in(['dine_in', 'takeaway', 'pickup'])],
            'priority' => ['nullable', Rule::in(['normal', 'high', 'urgent'])],
            'status' => ['nullable', Rule::in(['pending', 'accepted', 'preparing', 'ready'])],
            'limit' => ['nullable', 'integer', 'min:10', 'max:200'],
        ]);

        return response()->json([
            'data' => $this->workflow->getBoard($this->tenantContext->restaurant(), $validated),
        ]);
    }

    public function statistics(): JsonResponse
    {
        Gate::authorize('viewKitchen', Order::class);

        $board = $this->workflow->getBoard($this->tenantContext->restaurant(), ['limit' => 200]);

        return response()->json([
            'data' => [
                'board_version' => $board['board_version'],
                'server_now' => $board['server_now'],
                'statistics' => $board['statistics'],
            ],
        ]);
    }

    public function metrics(): JsonResponse
    {
        Gate::authorize('viewMetrics', Order::class);

        return response()->json([
            'data' => $this->workflow->getMetrics($this->tenantContext->restaurant()),
        ]);
    }

    public function stations(): JsonResponse
    {
        Gate::authorize('viewAny', KitchenStation::class);

        $list = $this->stations->list($this->tenantContext->restaurant());
        $list->load(['categories:id,name,kitchen_station_id', 'products:id,name,kitchen_station_id']);

        return response()->json(['data' => $list]);
    }

    public function storeStation(Request $request): JsonResponse
    {
        Gate::authorize('create', KitchenStation::class);

        $validated = $request->validate([
            'code' => ['required', 'string', 'min:2', 'max:40', 'regex:/^[A-Za-z0-9_-]+$/'],
            'name' => ['required', 'array'],
            'name.en' => ['required', 'string', 'min:2', 'max:120'],
            'name.fr' => ['nullable', 'string', 'max:120'],
            'name.ar' => ['nullable', 'string', 'max:120'],
            'color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'icon' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9_-]+$/'],
            'is_default' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]);

        $station = $this->stations->create($this->tenantContext->restaurant(), $validated, $request->user(), $request);

        return response()->json(['message' => 'Kitchen station created.', 'data' => $station], 201);
    }

    public function updateStation(KitchenStation $station, Request $request): JsonResponse
    {
        Gate::authorize('update', $station);

        $validated = $request->validate([
            'code' => ['sometimes', 'string', 'min:2', 'max:40', 'regex:/^[A-Za-z0-9_-]+$/'],
            'name' => ['sometimes', 'array'],
            'name.en' => ['sometimes', 'string', 'min:2', 'max:120'],
            'name.fr' => ['nullable', 'string', 'max:120'],
            'name.ar' => ['nullable', 'string', 'max:120'],
            'color' => ['sometimes', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'icon' => ['sometimes', 'string', 'max:40', 'regex:/^[A-Za-z0-9_-]+$/'],
            'is_default' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:9999'],
        ]);

        $updated = $this->stations->update($station, $validated, $request->user(), $request);

        return response()->json(['message' => 'Kitchen station updated.', 'data' => $updated]);
    }

    public function destroyStation(KitchenStation $station, Request $request): JsonResponse
    {
        Gate::authorize('delete', $station);

        $this->stations->delete($station, $request->user(), $request);

        return response()->json(['message' => 'Kitchen station removed.']);
    }

    public function assignStationItems(KitchenStation $station, Request $request): JsonResponse
    {
        Gate::authorize('assign', $station);

        $validated = $request->validate([
            'category_ids' => ['present', 'array'],
            'category_ids.*' => ['integer', 'min:1'],
            'product_ids' => ['present', 'array'],
            'product_ids.*' => ['integer', 'min:1'],
        ]);

        $updated = $this->stations->syncAssignments(
            $station,
            $validated['category_ids'],
            $validated['product_ids'],
            $request->user(),
            $request
        );

        return response()->json(['message' => 'Kitchen station routing updated.', 'data' => $updated]);
    }

    public function confirmOrder(Order $order, Request $request): JsonResponse
    {
        Gate::authorize('updateKitchenOrder', $order);

        $validated = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $updated = $this->workflow->confirmOrder($order, $request->user(), $validated['note'] ?? null, $request);

        return response()->json(['message' => 'Order confirmed for kitchen.', 'data' => $updated]);
    }

    public function startOrder(Order $order, Request $request): JsonResponse
    {
        Gate::authorize('updateKitchenOrder', $order);

        $validated = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $updated = $this->workflow->startOrder($order, $request->user(), $validated['note'] ?? null, $request);

        return response()->json(['message' => 'Order preparation started.', 'data' => $updated]);
    }

    public function readyOrder(Order $order, Request $request): JsonResponse
    {
        Gate::authorize('updateKitchenOrder', $order);

        $validated = $request->validate([
            'override_incomplete' => ['sometimes', 'boolean'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $updated = $this->workflow->markOrderReady(
            $order,
            $request->user(),
            (bool) ($validated['override_incomplete'] ?? false),
            $validated['note'] ?? null,
            $request
        );

        return response()->json(['message' => 'Order marked as ready.', 'data' => $updated]);
    }

    public function deliverOrder(Order $order, Request $request): JsonResponse
    {
        Gate::authorize('updateKitchenOrder', $order);

        $validated = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $updated = $this->workflow->deliverOrder($order, $request->user(), $validated['note'] ?? null, $request);

        return response()->json(['message' => 'Order delivered / completed.', 'data' => $updated]);
    }

    public function cancelOrder(Order $order, Request $request): JsonResponse
    {
        Gate::authorize('cancelKitchenOrder', $order);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:250'],
        ]);

        $updated = $this->workflow->cancelOrder($order, $request->user(), $validated['reason'], $request);

        return response()->json(['message' => 'Order cancelled from kitchen.', 'data' => $updated]);
    }

    public function startItem(OrderItem $item, Request $request): JsonResponse
    {
        Gate::authorize('update', $item);

        $updated = $this->workflow->startItem($item, $request->user(), $request);

        return response()->json(['message' => 'Item preparation started.', 'data' => $updated]);
    }

    public function completeItem(OrderItem $item, Request $request): JsonResponse
    {
        Gate::authorize('update', $item);

        $updated = $this->workflow->completeItem($item, $request->user(), $request);

        return response()->json(['message' => 'Item marked as completed.', 'data' => $updated]);
    }

    public function reopenItem(OrderItem $item, Request $request): JsonResponse
    {
        Gate::authorize('reopen', $item);

        $validated = $request->validate(['reason' => ['nullable', 'string', 'max:250']]);
        $updated = $this->workflow->reopenItem($item, $request->user(), $validated['reason'] ?? null, $request);

        return response()->json(['message' => 'Item reopened for preparation.', 'data' => $updated]);
    }
}
