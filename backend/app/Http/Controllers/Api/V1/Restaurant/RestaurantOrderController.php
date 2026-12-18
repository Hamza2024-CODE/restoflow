<?php

namespace App\Http\Controllers\Api\V1\Restaurant;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\OrderLifecycleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class RestaurantOrderController extends Controller
{
    public function __construct(
        private readonly OrderLifecycleService $lifecycle,
    ) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Order::class);

        $perPage = max(1, min(100, (int) $request->integer('per_page', 25)));
        $query = Order::query()
            ->with(['items', 'table:id,code,name,zone', 'menu:id,slug,name'])
            ->latest('id');

        if ($status = trim((string) $request->query('status', ''))) {
            $query->where('status', $status);
        }
        if ($type = trim((string) $request->query('order_type', ''))) {
            $query->where('order_type', $type);
        }
        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function ($q) use ($search): void {
                $q->where('order_number', 'like', '%'.$search.'%')
                    ->orWhere('customer_name', 'like', '%'.$search.'%')
                    ->orWhere('table_label_snapshot', 'like', '%'.$search.'%');
            });
        }

        return response()->json($query->paginate($perPage));
    }

    public function show(Order $order): JsonResponse
    {
        Gate::authorize('view', $order);

        return response()->json([
            'data' => $order->load(['items', 'statusHistory.actor:id,name', 'table', 'menu:id,slug,name']),
        ]);
    }

    public function updateStatus(Order $order, Request $request): JsonResponse
    {
        Gate::authorize('updateStatus', $order);

        $validated = $request->validate([
            'status' => ['required', Rule::in(array_map(fn (OrderStatus $s) => $s->value, OrderStatus::cases()))],
            'note' => ['nullable', 'string', 'max:500'],
            'rejection_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $next = OrderStatus::from($validated['status']);
        if (in_array($next, [OrderStatus::REJECTED, OrderStatus::CANCELLED, OrderStatus::COMPLETED], true)
            && ! $request->user()->hasRestaurantPermission($order->restaurant_id, 'orders.manage')) {
            return response()->json(['message' => 'This order transition requires orders.manage permission.'], 403);
        }

        $updated = $this->lifecycle->transition(
            order: $order,
            nextStatus: $next,
            actor: $request->user(),
            note: $validated['note'] ?? null,
            rejectionReason: $validated['rejection_reason'] ?? null,
            request: $request,
            actorType: $request->user()->hasRestaurantPermission($order->restaurant_id, 'orders.manage') ? 'staff' : 'kds',
        );

        return response()->json([
            'message' => 'Order status updated.',
            'data' => $updated,
        ]);
    }
}
