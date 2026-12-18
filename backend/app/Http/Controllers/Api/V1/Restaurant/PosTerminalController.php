<?php

namespace App\Http\Controllers\Api\V1\Restaurant;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Order;
use App\Models\PosHeldCart;
use App\Models\Product;
use App\Models\RestaurantSetting;
use App\Models\RestaurantTable;
use App\Services\PosCheckoutService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class PosTerminalController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly PosCheckoutService $checkout,
    ) {}

    public function catalog(Request $request): JsonResponse
    {
        Gate::authorize('viewPos', Order::class);

        $restaurant = $this->tenantContext->restaurant();
        $settings = RestaurantSetting::withoutGlobalScopes()->firstOrCreate(
            ['restaurant_id' => $restaurant->id],
            ['order_prefix' => 'ORD', 'supported_locales' => ['ar', 'fr', 'en']]
        );

        $categories = Category::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'name', 'sort_order', 'kitchen_station_id']);

        $productsQuery = Product::query()
            ->with([
                'variations' => fn ($q) => $q->where('is_available', true)->orderBy('sort_order'),
                'extras' => fn ($q) => $q->where('is_available', true)->orderBy('sort_order'),
                'images' => fn ($q) => $q->orderByDesc('is_primary')->orderBy('sort_order'),
                'category:id,name',
            ])
            ->orderBy('sort_order')
            ->orderBy('id');

        if ($categoryId = $request->integer('category_id')) {
            $productsQuery->where('category_id', $categoryId);
        }

        if ($request->boolean('available_only', false)) {
            $productsQuery->where('is_available', true);
        }

        if ($search = trim((string) $request->query('search', ''))) {
            $productsQuery->where(function ($q) use ($search): void {
                $q->where('sku', 'like', '%'.$search.'%')
                    ->orWhere('name', 'like', '%'.$search.'%');
            });
        }

        $products = $productsQuery->limit(250)->get();

        return response()->json([
            'data' => [
                'restaurant' => [
                    'uuid' => $restaurant->uuid,
                    'name' => $restaurant->name,
                    'currency_code' => $restaurant->currency_code,
                    'currency_minor_unit' => (int) $restaurant->currency_minor_unit,
                    'default_locale' => $restaurant->default_locale,
                ],
                'settings' => [
                    'tax_rate_bps' => (int) $settings->tax_rate_bps,
                    'tax_inclusive' => (bool) $settings->tax_inclusive,
                    'service_charge_bps' => (int) $settings->service_charge_bps,
                    'allow_dine_in' => (bool) $settings->allow_dine_in,
                    'allow_takeaway' => (bool) $settings->allow_takeaway,
                    'pos_require_open_register' => (bool) $settings->pos_require_open_register,
                    'pos_allow_partial_payment' => (bool) $settings->pos_allow_partial_payment,
                    'pos_allow_takeaway_anonymous' => (bool) $settings->pos_allow_takeaway_anonymous,
                    'pos_refund_requires_approval' => (bool) $settings->pos_refund_requires_approval,
                    'pos_max_cashier_discount_bps' => (int) $settings->pos_max_cashier_discount_bps,
                ],
                'categories' => $categories,
                'products' => $products,
            ],
        ]);
    }

    public function customers(Request $request): JsonResponse
    {
        Gate::authorize('viewPos', Order::class);

        $query = Customer::query()->orderByDesc('last_order_at')->orderBy('name');
        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', '%'.$search.'%')
                    ->orWhere('phone', 'like', '%'.$search.'%')
                    ->orWhere('email', 'like', '%'.$search.'%');
            });
        }

        return response()->json(['data' => $query->limit(50)->get()]);
    }

    public function storeCustomer(Request $request): JsonResponse
    {
        Gate::authorize('sellPos', Order::class);

        $restaurant = $this->tenantContext->restaurant();
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:160'],
            'phone' => ['required', 'string', 'min:5', 'max:32'],
            'email' => ['nullable', 'email', 'max:191'],
            'notes' => ['nullable', 'string', 'max:400'],
        ]);

        $customer = Customer::withoutGlobalScopes()->firstOrCreate(
            ['restaurant_id' => $restaurant->id, 'phone' => trim($validated['phone'])],
            [
                'name' => trim(strip_tags($validated['name'])),
                'email' => $validated['email'] ?? null,
                'notes' => isset($validated['notes']) ? trim(strip_tags($validated['notes'])) : null,
                'preferred_locale' => $restaurant->default_locale ?? 'en',
                'orders_count' => 0,
                'total_spent_minor' => 0,
            ]
        );

        return response()->json(['data' => $customer], 201);
    }

    public function tables(): JsonResponse
    {
        Gate::authorize('viewPos', Order::class);

        $tables = RestaurantTable::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $openOrdersByTable = Order::query()
            ->whereNotNull('table_id')
            ->whereNotIn('status', [
                OrderStatus::COMPLETED->value,
                OrderStatus::CANCELLED->value,
                OrderStatus::REJECTED->value,
            ])
            ->orderByDesc('id')
            ->get(['id', 'uuid', 'table_id', 'order_number', 'status', 'payment_status', 'total_minor', 'paid_minor'])
            ->groupBy('table_id');

        $payload = $tables->map(function (RestaurantTable $table) use ($openOrdersByTable) {
            return [
                ...$table->toArray(),
                'active_orders' => ($openOrdersByTable[$table->id] ?? collect())->values()->all(),
            ];
        });

        return response()->json(['data' => $payload]);
    }

    public function preview(Request $request): JsonResponse
    {
        Gate::authorize('viewPos', Order::class);

        $validated = $request->validate([
            'currency_code' => ['nullable', 'string', 'size:3'],
            'coupon_code' => ['nullable', 'string', 'max:40'],
            'custom_discount_type' => ['nullable', Rule::in(['percentage_bps', 'fixed_minor'])],
            'custom_discount_value' => ['nullable', 'integer', 'min:0'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['nullable', 'integer'],
            'items.*.product_uuid' => ['nullable', 'string'],
            'items.*.variation_id' => ['nullable', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:200'],
            'items.*.extras' => ['nullable', 'array'],
            'items.*.extras.*.extra_id' => ['nullable', 'integer'],
            'items.*.extras.*.id' => ['nullable', 'integer'],
            'items.*.extras.*.quantity' => ['nullable', 'integer', 'min:1', 'max:20'],
        ]);

        return response()->json([
            'data' => $this->checkout->previewTotals($this->tenantContext->restaurant(), $validated, $request->user()),
        ]);
    }

    public function checkout(Request $request): JsonResponse
    {
        Gate::authorize('sellPos', Order::class);

        $validated = $request->validate([
            'order_type' => ['required', Rule::in(['dine_in', 'takeaway'])],
            'table_id' => ['nullable', 'integer'],
            'allow_occupied_table' => ['sometimes', 'boolean'],
            'customer_id' => ['nullable', 'integer'],
            'customer_name' => ['nullable', 'string', 'max:160'],
            'customer_phone' => ['nullable', 'string', 'max:32'],
            'customer_notes' => ['nullable', 'string', 'max:500'],
            'kitchen_notes' => ['nullable', 'string', 'max:500'],
            'priority' => ['nullable', Rule::in(['normal', 'high', 'urgent'])],
            'locale' => ['nullable', Rule::in(['en', 'fr', 'ar'])],
            'currency_code' => ['nullable', 'string', 'size:3'],
            'register_uuid' => ['nullable', 'string', 'max:64'],
            'register_session_uuid' => ['nullable', 'string', 'max:64'],
            'coupon_code' => ['nullable', 'string', 'max:40'],
            'custom_discount_type' => ['nullable', Rule::in(['percentage_bps', 'fixed_minor'])],
            'custom_discount_value' => ['nullable', 'integer', 'min:0'],
            'defer_payment' => ['sometimes', 'boolean'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['nullable', 'integer'],
            'items.*.product_uuid' => ['nullable', 'string'],
            'items.*.variation_id' => ['nullable', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:200'],
            'items.*.notes' => ['nullable', 'string', 'max:240'],
            'items.*.extras' => ['nullable', 'array'],
            'items.*.extras.*.extra_id' => ['nullable', 'integer'],
            'items.*.extras.*.id' => ['nullable', 'integer'],
            'items.*.extras.*.quantity' => ['nullable', 'integer', 'min:1', 'max:20'],
            'payments' => ['nullable', 'array'],
            'payments.*.method' => ['required', Rule::in(['cash', 'manual_card', 'manual_other'])],
            'payments.*.amount_minor' => ['required', 'integer', 'min:1'],
            'payments.*.received_minor' => ['nullable', 'integer', 'min:1'],
            'payments.*.currency_code' => ['nullable', 'string', 'size:3'],
            'payments.*.external_reference' => ['nullable', 'string', 'max:120'],
            'payments.*.notes' => ['nullable', 'string', 'max:280'],
            'payments.*.card_number' => ['nullable', 'string'],
            'payments.*.cvv' => ['nullable', 'string'],
            'payments.*.pin' => ['nullable', 'string'],
        ]);

        $idempotencyKey = $request->header('Idempotency-Key') ?: ($request->input('idempotency_key') ? (string) $request->input('idempotency_key') : null);

        $result = $this->checkout->checkout(
            $this->tenantContext->restaurant(),
            $validated,
            $request->user(),
            $idempotencyKey,
            $request
        );

        return response()->json([
            'message' => $result['idempotent_replay'] ? 'Idempotent POS replay returned existing order.' : 'POS order completed.',
            'idempotent_replay' => $result['idempotent_replay'],
            'data' => $result['order'],
            'receipt' => $result['receipt'],
        ], $result['idempotent_replay'] ? 200 : 201);
    }

    public function orders(Request $request): JsonResponse
    {
        Gate::authorize('viewPos', Order::class);

        $perPage = max(1, min(100, (int) $request->integer('per_page', 25)));
        $query = Order::query()
            ->with(['items', 'payments', 'refunds', 'table:id,code,name,zone', 'cashier:id,name'])
            ->latest('id');

        if ($source = trim((string) $request->query('source', ''))) {
            $query->where('source', $source);
        }
        if ($paymentStatus = trim((string) $request->query('payment_status', ''))) {
            $query->where('payment_status', $paymentStatus);
        }
        if ($orderType = trim((string) $request->query('order_type', ''))) {
            $query->where('order_type', $orderType);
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

    public function showOrder(Order $order): JsonResponse
    {
        Gate::authorize('viewPos', Order::class);

        $order->load(['items', 'payments.transactions', 'refunds.requester:id,name', 'refunds.approver:id,name', 'statusHistory', 'table', 'cashier:id,name']);

        return response()->json([
            'data' => $order,
            'receipt' => $this->checkout->buildReceiptPayload($order),
        ]);
    }

    public function collectPayment(Order $order, Request $request): JsonResponse
    {
        Gate::authorize('collectPosPayment', $order);

        $validated = $request->validate([
            'register_uuid' => ['nullable', 'string', 'max:64'],
            'register_session_uuid' => ['nullable', 'string', 'max:64'],
            'payments' => ['required', 'array', 'min:1'],
            'payments.*.method' => ['required', Rule::in(['cash', 'manual_card', 'manual_other'])],
            'payments.*.amount_minor' => ['required', 'integer', 'min:1'],
            'payments.*.received_minor' => ['nullable', 'integer', 'min:1'],
            'payments.*.currency_code' => ['nullable', 'string', 'size:3'],
            'payments.*.external_reference' => ['nullable', 'string', 'max:120'],
            'payments.*.notes' => ['nullable', 'string', 'max:280'],
            'payments.*.card_number' => ['nullable', 'string'],
            'payments.*.cvv' => ['nullable', 'string'],
            'payments.*.pin' => ['nullable', 'string'],
        ]);

        $idempotencyKey = $request->header('Idempotency-Key') ?: ($request->input('idempotency_key') ? (string) $request->input('idempotency_key') : null);

        $result = $this->checkout->collectOrderPayment(
            $order,
            $validated['payments'],
            $request->user(),
            $validated['register_uuid'] ?? null,
            $validated['register_session_uuid'] ?? null,
            $idempotencyKey,
            $request
        );

        return response()->json([
            'message' => 'Payment recorded successfully.',
            'idempotent_replay' => $result['idempotent_replay'],
            'data' => $result['order'],
            'receipt' => $result['receipt'],
        ], $result['idempotent_replay'] ? 200 : 201);
    }

    public function heldCarts(Request $request): JsonResponse
    {
        Gate::authorize('viewPos', Order::class);

        $carts = PosHeldCart::query()
            ->where('cashier_id', $request->user()->id)
            ->latest('id')
            ->limit(25)
            ->get();

        return response()->json(['data' => $carts]);
    }

    public function holdCart(Request $request): JsonResponse
    {
        Gate::authorize('sellPos', Order::class);

        $restaurant = $this->tenantContext->restaurant();
        $validated = $request->validate([
            'label' => ['required', 'string', 'min:1', 'max:120'],
            'order_type' => ['required', Rule::in(['dine_in', 'takeaway'])],
            'table_id' => ['nullable', 'integer'],
            'cart_payload' => ['required', 'array'],
        ]);

        if (! empty($validated['table_id'])) {
            $owned = RestaurantTable::withoutGlobalScopes()
                ->where('restaurant_id', $restaurant->id)
                ->where('id', (int) $validated['table_id'])
                ->exists();
            if (! $owned) {
                return response()->json(['message' => 'Selected table does not belong to this restaurant.'], 422);
            }
        }

        $held = PosHeldCart::create([
            'restaurant_id' => $restaurant->id,
            'cashier_id' => $request->user()->id,
            'table_id' => $validated['table_id'] ?? null,
            'label' => trim(strip_tags($validated['label'])),
            'order_type' => $validated['order_type'],
            'cart_payload' => $validated['cart_payload'],
        ]);

        return response()->json(['message' => 'Cart held cleanly.', 'data' => $held], 201);
    }

    public function releaseHeldCart(PosHeldCart $heldCart, Request $request): JsonResponse
    {
        Gate::authorize('sellPos', Order::class);

        if ((int) $heldCart->cashier_id !== (int) $request->user()->id
            && ! $request->user()->hasRestaurantPermission($heldCart->restaurant_id, 'pos.registers.manage')) {
            return response()->json(['message' => 'You can only resume or discard your own held carts.'], 403);
        }

        $heldCart->delete();

        return response()->json(['message' => 'Held cart removed.']);
    }
}
