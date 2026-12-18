<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentStatus;
use App\Enums\QrType;
use App\Enums\RestaurantStatus;
use App\Models\Customer;
use App\Models\Discount;
use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\MenuProduct;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
use App\Models\Product;
use App\Models\ProductExtra;
use App\Models\ProductVariation;
use App\Models\QrCode;
use App\Models\Restaurant;
use App\Models\RestaurantSetting;
use App\Models\RestaurantTable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Authoritative server-side cart validation, pricing calculation, coupon enforcement,
 * idempotent order placement, and immutable snapshot persistence.
 */
class OrderCalculationService
{
    public function __construct(
        private readonly MenuRenderingService $menuRenderer,
        private readonly OrderNotificationService $notifications,
        private readonly KitchenStationService $stationService,
    ) {}

    /**
     * Validates cart items and computes subtotal, discount, tax, service charge, and total on the server.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function previewTotals(array $input): array
    {
        $context = $this->resolveContext($input);

        return $this->computeAuthoritativePricing($context['restaurant'], $context['settings'], $context['menu'], $input);
    }

    /**
     * Places an order inside a serializable/atomic database transaction with strict server-side pricing
     * and idempotency-key replay protection.
     *
     * @param  array<string, mixed>  $input
     * @return array{order: Order, idempotent_replay: bool}
     */
    public function placePublicOrder(array $input, ?string $idempotencyKey = null): array
    {
        $context = $this->resolveContext($input);
        /** @var Restaurant $restaurant */
        $restaurant = $context['restaurant'];
        /** @var RestaurantSetting $settings */
        $settings = $context['settings'];
        /** @var Menu $menu */
        $menu = $context['menu'];
        /** @var QrCode|null $qrCode */
        $qrCode = $context['qr_code'];
        /** @var RestaurantTable|null $table */
        $table = $context['table'];
        /** @var OrderType $orderType */
        $orderType = $context['order_type'];

        $normalizedIdempotencyKey = $idempotencyKey ? trim($idempotencyKey) : null;
        $payloadHash = $normalizedIdempotencyKey ? $this->hashOrderIntent($restaurant->id, $orderType->value, $table?->id, $input) : null;

        if ($normalizedIdempotencyKey) {
            $existing = Order::withoutGlobalScopes()
                ->with(['items', 'statusHistory', 'table', 'restaurant'])
                ->where('restaurant_id', $restaurant->id)
                ->where('idempotency_key', $normalizedIdempotencyKey)
                ->first();

            if ($existing) {
                if ($existing->idempotency_hash !== $payloadHash) {
                    abort(409, 'Idempotency key was reused with different order details.');
                }

                return ['order' => $existing, 'idempotent_replay' => true];
            }
        }

        if ($settings->require_customer_phone && empty(trim((string) ($input['customer_phone'] ?? '')))) {
            throw ValidationException::withMessages(['customer_phone' => ['Customer phone number is required for this restaurant.']]);
        }

        $paymentMethod = (string) ($input['payment_method'] ?? 'cash');
        if ($paymentMethod === 'cash' && ! $settings->cash_payment_enabled) {
            throw ValidationException::withMessages(['payment_method' => ['Cash payment is currently disabled for this restaurant.']]);
        }
        if ($paymentMethod === 'online') {
            throw ValidationException::withMessages(['payment_method' => ['Online payment checkout is configured through the billing module.']]);
        }

        return DB::transaction(function () use (
            $restaurant,
            $settings,
            $menu,
            $qrCode,
            $table,
            $orderType,
            $input,
            $paymentMethod,
            $normalizedIdempotencyKey,
            $payloadHash
        ): array {
            if ($normalizedIdempotencyKey) {
                $existing = Order::withoutGlobalScopes()
                    ->with(['items', 'statusHistory', 'table', 'restaurant'])
                    ->where('restaurant_id', $restaurant->id)
                    ->where('idempotency_key', $normalizedIdempotencyKey)
                    ->lockForUpdate()
                    ->first();

                if ($existing) {
                    if ($existing->idempotency_hash !== $payloadHash) {
                        abort(409, 'Idempotency key conflict.');
                    }

                    return ['order' => $existing, 'idempotent_replay' => true];
                }
            }

            $pricing = $this->computeAuthoritativePricing($restaurant, $settings, $menu, $input);

            if ($pricing['discount'] instanceof Discount) {
                /** @var Discount $discountModel */
                $discountModel = $pricing['discount'];
                $incremented = Discount::withoutGlobalScopes()
                    ->where('id', $discountModel->id)
                    ->where(function ($q): void {
                        $q->whereNull('usage_limit')
                            ->orWhereColumn('used_count', '<', 'usage_limit');
                    })
                    ->increment('used_count');

                if ($incremented !== 1) {
                    throw ValidationException::withMessages(['coupon_code' => ['This coupon has reached its usage limit.']]);
                }
            }

            $customerPhone = isset($input['customer_phone']) ? trim((string) $input['customer_phone']) : null;
            $customerName = trim(strip_tags((string) $input['customer_name']));
            $locale = in_array($input['locale'] ?? null, ['en', 'fr', 'ar'], true)
                ? (string) $input['locale']
                : ($menu->default_locale ?? $restaurant->default_locale ?? 'en');

            $customerId = null;
            if ($customerPhone) {
                $customer = Customer::withoutGlobalScopes()->firstOrCreate(
                    ['restaurant_id' => $restaurant->id, 'phone' => $customerPhone],
                    [
                        'name' => $customerName,
                        'preferred_locale' => $locale,
                        'orders_count' => 0,
                        'total_spent_minor' => 0,
                    ]
                );
                $customer->forceFill([
                    'name' => $customerName,
                    'preferred_locale' => $locale,
                    'orders_count' => (int) $customer->orders_count + 1,
                    'total_spent_minor' => (int) $customer->total_spent_minor + $pricing['total_minor'],
                    'last_order_at' => now(),
                ])->save();
                $customerId = $customer->id;
            }

            $initialStatus = $settings->auto_accept_orders ? OrderStatus::ACCEPTED : OrderStatus::PENDING;
            $trackingToken = $this->generateUniqueTrackingToken();
            $orderNumber = $this->generateOrderNumber($restaurant, $settings);

            $tableLabelSnapshot = null;
            if ($table) {
                $tName = $table->name[$locale] ?? $table->name['en'] ?? $table->code;
                $tableLabelSnapshot = $table->code.' — '.$tName;
            }

            $now = now();
            $this->stationService->ensureDefaultStation($restaurant);

            $order = Order::create([
                'restaurant_id' => $restaurant->id,
                'customer_id' => $customerId,
                'table_id' => $table?->id,
                'qr_code_id' => $qrCode?->id,
                'menu_id' => $menu->id,
                'discount_id' => $pricing['discount']?->id,
                'order_number' => $orderNumber,
                'tracking_token' => $trackingToken,
                'idempotency_key' => $normalizedIdempotencyKey,
                'idempotency_hash' => $payloadHash,
                'order_type' => $orderType,
                'status' => $initialStatus,
                'priority' => 'normal',
                'priority_score' => $orderType === OrderType::DINE_IN ? 115 : 100,
                'priority_reason' => 'standard',
                'customer_name' => $customerName,
                'customer_phone' => $customerPhone ?: null,
                'table_label_snapshot' => $tableLabelSnapshot,
                'currency_code' => $restaurant->currency_code,
                'subtotal_minor' => $pricing['subtotal_minor'],
                'discount_minor' => $pricing['discount_minor'],
                'tax_minor' => $pricing['tax_minor'],
                'service_charge_minor' => $pricing['service_charge_minor'],
                'total_minor' => $pricing['total_minor'],
                'payment_method' => $paymentMethod,
                'payment_status' => PaymentStatus::UNPAID,
                'customer_notes' => isset($input['customer_notes']) ? mb_substr(trim(strip_tags((string) $input['customer_notes'])), 0, 500) : null,
                'estimated_prep_minutes' => $pricing['estimated_prep_minutes'],
                'kitchen_received_at' => $now,
                'accepted_at' => $initialStatus === OrderStatus::ACCEPTED ? $now : null,
                'kds_updated_at' => $now,
                'locale' => $locale,
            ]);

            foreach ($pricing['items'] as $line) {
                OrderItem::create([
                    'restaurant_id' => $restaurant->id,
                    'order_id' => $order->id,
                    'product_id' => $line['product_id'],
                    'product_variation_id' => $line['product_variation_id'],
                    'kitchen_station_id' => $line['kitchen_station_id'],
                    'product_name_snapshot' => $line['product_name_snapshot'],
                    'variation_name_snapshot' => $line['variation_name_snapshot'],
                    'station_name_snapshot' => $line['station_name_snapshot'],
                    'unit_price_minor' => $line['unit_price_minor'],
                    'extras_unit_minor' => $line['extras_unit_minor'],
                    'quantity' => $line['quantity'],
                    'line_total_minor' => $line['line_total_minor'],
                    'extras_snapshot' => $line['extras_snapshot'],
                    'notes' => $line['notes'],
                    'kitchen_status' => 'pending',
                    'requires_kitchen' => true,
                ]);
            }

            OrderStatusHistory::create([
                'restaurant_id' => $restaurant->id,
                'order_id' => $order->id,
                'from_status' => null,
                'to_status' => $initialStatus->value,
                'actor_type' => 'customer',
                'note' => 'Order placed via '.$orderType->value,
                'changed_at' => now(),
            ]);

            $this->notifications->notifyOrderCreated($order);

            return [
                'order' => $order->fresh(['items', 'statusHistory', 'table', 'restaurant']),
                'idempotent_replay' => false,
            ];
        });
    }

    /**
     * Resolves restaurant, settings, published menu, QR code, and table exclusively from authoritative DB state.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function resolveContext(array $input): array
    {
        $qrCode = null;
        $table = null;
        $restaurant = null;
        $menu = null;

        if (! empty($input['qr_token'])) {
            $token = (string) $input['qr_token'];
            if (! preg_match('/^[a-f0-9]{64}$/i', $token)) {
                throw ValidationException::withMessages(['qr_token' => ['Invalid QR ordering token format.']]);
            }

            $qrCode = QrCode::withoutGlobalScopes()
                ->where('token', $token)
                ->where('is_active', true)
                ->whereNull('revoked_at')
                ->first();

            if (! $qrCode) {
                throw ValidationException::withMessages(['qr_token' => ['This QR code is invalid or has been revoked.']]);
            }

            $restaurant = Restaurant::query()
                ->where('id', $qrCode->restaurant_id)
                ->whereIn('status', [RestaurantStatus::ACTIVE->value, RestaurantStatus::APPROVED->value])
                ->first();

            if (! $restaurant) {
                throw ValidationException::withMessages(['qr_token' => ['This restaurant is not currently accepting orders.']]);
            }

            if ($qrCode->qr_type === QrType::TABLE) {
                $table = RestaurantTable::withoutGlobalScopes()
                    ->where('restaurant_id', $restaurant->id)
                    ->where('id', $qrCode->table_id)
                    ->whereNull('deleted_at')
                    ->where('is_active', true)
                    ->where('status', '!=', 'disabled')
                    ->first();

                if (! $table) {
                    throw ValidationException::withMessages(['qr_token' => ['The table linked to this QR code is disabled or unavailable.']]);
                }
            }

            $menuSlug = null;
            if ($qrCode->menu_id) {
                $menuModel = Menu::withoutGlobalScopes()
                    ->where('restaurant_id', $restaurant->id)
                    ->whereNull('deleted_at')
                    ->find($qrCode->menu_id);
                if (! $menuModel) {
                    throw ValidationException::withMessages(['menu' => ['The menu assigned to this QR code is unavailable.']]);
                }
                $menuSlug = $menuModel->slug;
            } elseif (! empty($input['menu_slug'])) {
                $menuSlug = (string) $input['menu_slug'];
            }

            $resolvedPublic = $this->menuRenderer->resolvePublicMenu($restaurant->slug, $menuSlug);
            if ($resolvedPublic === null) {
                throw ValidationException::withMessages(['menu' => ['No published digital menu is currently available for ordering.']]);
            }

            $menu = Menu::withoutGlobalScopes()
                ->where('restaurant_id', $restaurant->id)
                ->where('slug', $resolvedPublic['menu']['slug'])
                ->firstOrFail();
        } else {
            $restaurantSlug = (string) ($input['restaurant_slug'] ?? '');
            $menuSlug = ! empty($input['menu_slug']) ? (string) $input['menu_slug'] : null;

            if ($restaurantSlug === '') {
                throw ValidationException::withMessages(['qr_token' => ['A valid QR token or restaurant menu slug is required.']]);
            }

            $resolvedPublic = $this->menuRenderer->resolvePublicMenu($restaurantSlug, $menuSlug);
            if ($resolvedPublic === null) {
                throw ValidationException::withMessages(['restaurant_slug' => ['This restaurant menu is unavailable or unpublished.']]);
            }

            $restaurant = Restaurant::query()->where('slug', $restaurantSlug)->firstOrFail();
            $menu = Menu::withoutGlobalScopes()
                ->where('restaurant_id', $restaurant->id)
                ->where('slug', $resolvedPublic['menu']['slug'])
                ->firstOrFail();
        }

        $settings = RestaurantSetting::withoutGlobalScopes()
            ->firstOrCreate(
                ['restaurant_id' => $restaurant->id],
                ['order_prefix' => 'ORD', 'supported_locales' => ['ar', 'fr', 'en']]
            );

        $requestedType = (string) ($input['order_type'] ?? ($table ? OrderType::DINE_IN->value : OrderType::TAKEAWAY->value));
        $orderType = OrderType::tryFrom($requestedType);
        if (! $orderType) {
            throw ValidationException::withMessages(['order_type' => ['Unsupported order type.']]);
        }

        if ($orderType === OrderType::DINE_IN && ! $table) {
            throw ValidationException::withMessages(['order_type' => ['Dine-in ordering requires an active table QR code scan.']]);
        }

        if ($qrCode?->qr_type === QrType::TAKEAWAY && $orderType === OrderType::DINE_IN) {
            throw ValidationException::withMessages(['order_type' => ['Takeaway QR codes cannot place dine-in table orders.']]);
        }

        if ($orderType === OrderType::DINE_IN && ! $settings->allow_dine_in) {
            throw ValidationException::withMessages(['order_type' => ['Dine-in ordering is disabled by this restaurant.']]);
        }
        if ($orderType === OrderType::TAKEAWAY && ! $settings->allow_takeaway) {
            throw ValidationException::withMessages(['order_type' => ['Takeaway ordering is disabled by this restaurant.']]);
        }
        if ($orderType === OrderType::PICKUP && ! $settings->allow_pickup) {
            throw ValidationException::withMessages(['order_type' => ['Pickup ordering is disabled by this restaurant.']]);
        }

        return [
            'restaurant' => $restaurant,
            'settings' => $settings,
            'menu' => $menu,
            'qr_code' => $qrCode,
            'table' => $table,
            'order_type' => $orderType,
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function computeAuthoritativePricing(Restaurant $restaurant, RestaurantSetting $settings, Menu $menu, array $input): array
    {
        $rawItems = $input['items'] ?? [];
        if (! is_array($rawItems) || count($rawItems) === 0) {
            throw ValidationException::withMessages(['items' => ['At least one menu item is required to place an order.']]);
        }

        $usesCustomMenuPivots = MenuCategory::withoutGlobalScopes()
            ->where('restaurant_id', $restaurant->id)
            ->where('menu_id', $menu->id)
            ->exists();

        $visibleCategoryIds = $usesCustomMenuPivots
            ? MenuCategory::withoutGlobalScopes()
                ->where('restaurant_id', $restaurant->id)
                ->where('menu_id', $menu->id)
                ->where('is_visible', true)
                ->pluck('category_id')
                ->all()
            : [];

        $visibleProductIds = $usesCustomMenuPivots
            ? MenuProduct::withoutGlobalScopes()
                ->where('restaurant_id', $restaurant->id)
                ->where('menu_id', $menu->id)
                ->where('is_visible', true)
                ->pluck('product_id')
                ->all()
            : [];

        $calculatedItems = [];
        $subtotalMinor = 0;
        $maxPrepMinutes = 0;

        foreach ($rawItems as $index => $rawLine) {
            $productUuid = isset($rawLine['product_uuid']) ? trim((string) $rawLine['product_uuid']) : null;
            $productId = isset($rawLine['product_id']) ? (int) $rawLine['product_id'] : 0;
            $quantity = (int) ($rawLine['quantity'] ?? 0);

            if ($quantity < 1 || $quantity > 50) {
                throw ValidationException::withMessages(["items.{$index}.quantity" => ['Item quantity must be between 1 and 50.']]);
            }

            $productQuery = Product::withoutGlobalScopes()
                ->where('restaurant_id', $restaurant->id)
                ->whereNull('deleted_at')
                ->with(['category' => fn ($q) => $q->withoutGlobalScopes()]);

            $product = $productUuid
                ? $productQuery->where('uuid', $productUuid)->first()
                : $productQuery->find($productId);

            if (! $product || ! $product->is_available || ($product->category && ! $product->category->is_active)) {
                throw ValidationException::withMessages(["items.{$index}.product_id" => ['Selected product is unavailable or does not belong to this restaurant.']]);
            }

            if ($usesCustomMenuPivots && (! in_array($product->category_id, $visibleCategoryIds, true) || ! in_array($product->id, $visibleProductIds, true))) {
                throw ValidationException::withMessages(["items.{$index}.product_id" => ['Selected product is not published on this menu.']]);
            }

            $unitPriceMinor = (int) $product->base_price_minor;
            $variationId = isset($rawLine['variation_id']) ? (int) $rawLine['variation_id'] : null;
            $variationNameSnapshot = null;

            if ($variationId !== null) {
                $variation = ProductVariation::withoutGlobalScopes()
                    ->where('restaurant_id', $restaurant->id)
                    ->where('product_id', $product->id)
                    ->where('is_available', true)
                    ->find($variationId);

                if (! $variation) {
                    throw ValidationException::withMessages(["items.{$index}.variation_id" => ['Invalid or unavailable variation selected for this product.']]);
                }

                $unitPriceMinor = $variation->pricing_mode === 'override' && $variation->price_minor !== null
                    ? (int) $variation->price_minor
                    : max(0, (int) $product->base_price_minor + (int) ($variation->price_delta_minor ?? 0));
                $variationNameSnapshot = $variation->name;
            }

            $extrasUnitMinor = 0;
            $extrasSnapshot = [];
            $rawExtras = $rawLine['extras'] ?? [];
            if (is_array($rawExtras)) {
                $seenExtraIds = [];
                foreach ($rawExtras as $eIdx => $rawExtra) {
                    $extraId = (int) ($rawExtra['extra_id'] ?? $rawExtra['id'] ?? 0);
                    $extraQty = (int) ($rawExtra['quantity'] ?? 1);
                    if (in_array($extraId, $seenExtraIds, true)) {
                        throw ValidationException::withMessages(["items.{$index}.extras.{$eIdx}.extra_id" => ['Duplicate extra in the same line item.']]);
                    }
                    $seenExtraIds[] = $extraId;

                    $extra = ProductExtra::withoutGlobalScopes()
                        ->where('restaurant_id', $restaurant->id)
                        ->where('product_id', $product->id)
                        ->where('is_available', true)
                        ->find($extraId);

                    if (! $extra) {
                        throw ValidationException::withMessages(["items.{$index}.extras.{$eIdx}.extra_id" => ['Invalid or unavailable add-on selected for this product.']]);
                    }

                    if ($extraQty < 1 || $extraQty > max(1, (int) $extra->max_quantity)) {
                        throw ValidationException::withMessages(["items.{$index}.extras.{$eIdx}.quantity" => ["Extra quantity exceeds maximum allowed ({$extra->max_quantity})."]]);
                    }

                    $extrasUnitMinor += ((int) $extra->price_minor) * $extraQty;
                    $extrasSnapshot[] = [
                        'id' => $extra->id,
                        'name' => $extra->name,
                        'unit_price_minor' => (int) $extra->price_minor,
                        'quantity' => $extraQty,
                        'total_minor' => ((int) $extra->price_minor) * $extraQty,
                    ];
                }
            }

            $lineTotalMinor = ($unitPriceMinor + $extrasUnitMinor) * $quantity;
            $subtotalMinor += $lineTotalMinor;
            $maxPrepMinutes = max($maxPrepMinutes, (int) ($product->prep_time_minutes ?? 10));

            $stationInfo = $this->stationService->resolveForProduct($restaurant, $product);

            $calculatedItems[] = [
                'product_id' => $product->id,
                'product_variation_id' => $variationId,
                'kitchen_station_id' => $stationInfo['station_id'],
                'product_name_snapshot' => $product->name,
                'variation_name_snapshot' => $variationNameSnapshot,
                'station_name_snapshot' => $stationInfo['station_name'],
                'unit_price_minor' => $unitPriceMinor,
                'extras_unit_minor' => $extrasUnitMinor,
                'quantity' => $quantity,
                'line_total_minor' => $lineTotalMinor,
                'extras_snapshot' => $extrasSnapshot,
                'notes' => isset($rawLine['notes']) ? mb_substr(trim(strip_tags((string) $rawLine['notes'])), 0, 240) : null,
            ];
        }

        $discount = null;
        $discountMinor = 0;
        if (! empty($input['coupon_code'])) {
            $code = mb_strtolower(trim((string) $input['coupon_code']));
            $discount = Discount::withoutGlobalScopes()
                ->where('restaurant_id', $restaurant->id)
                ->whereNull('deleted_at')
                ->whereRaw('LOWER(code) = ?', [$code])
                ->first();

            if (! $discount || ! $discount->is_active) {
                throw ValidationException::withMessages(['coupon_code' => ['Coupon code is invalid or inactive.']]);
            }
            $now = now();
            if ($discount->starts_at && $discount->starts_at->isAfter($now)) {
                throw ValidationException::withMessages(['coupon_code' => ['This promotion is not active yet.']]);
            }
            if ($discount->ends_at && $discount->ends_at->isBefore($now)) {
                throw ValidationException::withMessages(['coupon_code' => ['This coupon has expired.']]);
            }
            if ($discount->usage_limit !== null && (int) $discount->used_count >= (int) $discount->usage_limit) {
                throw ValidationException::withMessages(['coupon_code' => ['Coupon usage limit has been reached.']]);
            }
            if ($subtotalMinor < (int) $discount->min_order_minor) {
                throw ValidationException::withMessages(['coupon_code' => ['Order subtotal does not meet the minimum amount for this coupon.']]);
            }

            if ($discount->discount_type === 'percentage_bps') {
                $discountMinor = (int) round(($subtotalMinor * (int) $discount->value) / 10000);
                if ($discount->max_discount_minor !== null) {
                    $discountMinor = min($discountMinor, (int) $discount->max_discount_minor);
                }
            } else {
                $discountMinor = (int) $discount->value;
            }
            $discountMinor = min($subtotalMinor, max(0, $discountMinor));
        }

        $taxableBase = max(0, $subtotalMinor - $discountMinor);
        $taxRateBps = (int) $settings->tax_rate_bps;
        $serviceBps = (int) $settings->service_charge_bps;

        if ($taxRateBps > 0) {
            $taxMinor = $settings->tax_inclusive
                ? $taxableBase - (int) round(($taxableBase * 10000) / (10000 + $taxRateBps))
                : (int) round(($taxableBase * $taxRateBps) / 10000);
        } else {
            $taxMinor = 0;
        }

        $serviceChargeMinor = $serviceBps > 0
            ? (int) round(($taxableBase * $serviceBps) / 10000)
            : 0;

        $totalMinor = $taxableBase + ($settings->tax_inclusive ? 0 : $taxMinor) + $serviceChargeMinor;

        return [
            'currency_code' => $restaurant->currency_code,
            'currency_minor_unit' => $restaurant->currency_minor_unit,
            'subtotal_minor' => $subtotalMinor,
            'discount_minor' => $discountMinor,
            'tax_minor' => $taxMinor,
            'tax_inclusive' => (bool) $settings->tax_inclusive,
            'service_charge_minor' => $serviceChargeMinor,
            'total_minor' => $totalMinor,
            'estimated_prep_minutes' => $maxPrepMinutes ?: 15,
            'discount' => $discount,
            'items' => $calculatedItems,
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function hashOrderIntent(int $restaurantId, string $orderType, ?int $tableId, array $input): string
    {
        $normalized = [
            'restaurant_id' => $restaurantId,
            'order_type' => $orderType,
            'table_id' => $tableId,
            'coupon_code' => mb_strtolower(trim((string) ($input['coupon_code'] ?? ''))),
            'items' => array_map(fn ($line) => [
                'product_id' => (int) ($line['product_id'] ?? 0),
                'product_uuid' => (string) ($line['product_uuid'] ?? ''),
                'variation_id' => isset($line['variation_id']) ? (int) $line['variation_id'] : null,
                'quantity' => (int) ($line['quantity'] ?? 0),
                'extras' => array_map(fn ($e) => [
                    'extra_id' => (int) ($e['extra_id'] ?? $e['id'] ?? 0),
                    'quantity' => (int) ($e['quantity'] ?? 1),
                ], is_array($line['extras'] ?? null) ? $line['extras'] : []),
            ], $input['items'] ?? []),
        ];

        return hash('sha256', json_encode($normalized) ?: '');
    }

    private function generateUniqueTrackingToken(): string
    {
        do {
            $token = bin2hex(random_bytes(32));
        } while (Order::withoutGlobalScopes()->where('tracking_token', $token)->exists());

        return $token;
    }

    private function generateOrderNumber(Restaurant $restaurant, RestaurantSetting $settings): string
    {
        $prefix = preg_replace('/[^A-Z0-9]/', '', mb_strtoupper($settings->order_prefix ?: 'ORD')) ?: 'ORD';
        $todayCount = Order::withoutGlobalScopes()
            ->where('restaurant_id', $restaurant->id)
            ->whereDate('created_at', now()->toDateString())
            ->count();

        $seq = $todayCount + 1;
        do {
            $candidate = sprintf('%s-%s-%04d', $prefix, now()->format('ymd'), $seq++);
        } while (Order::withoutGlobalScopes()->where('restaurant_id', $restaurant->id)->where('order_number', $candidate)->exists());

        return $candidate;
    }
}
