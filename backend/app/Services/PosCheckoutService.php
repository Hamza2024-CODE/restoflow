<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentStatus;
use App\Models\CashRegisterSession;
use App\Models\Customer;
use App\Models\Discount;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Models\Restaurant;
use App\Models\RestaurantSetting;
use App\Models\RestaurantTable;
use App\Models\User;
use App\Services\Payments\PaymentGatewayRegistry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PosCheckoutService
{
    public function __construct(
        private readonly FinancialCalculationService $financial,
        private readonly CashRegisterService $registers,
        private readonly PaymentGatewayRegistry $gateways,
        private readonly OrderNotificationService $notifications,
        private readonly KitchenStationService $stationService,
        private readonly SecurityAuditService $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function previewTotals(Restaurant $restaurant, array $input, User $actor): array
    {
        $settings = $this->resolveSettings($restaurant);

        if (! empty($input['currency_code']) && mb_strtoupper((string) $input['currency_code']) !== mb_strtoupper($restaurant->currency_code)) {
            throw ValidationException::withMessages(['currency_code' => ['Currency does not match restaurant base currency.']]);
        }

        return $this->financial->calculatePosOrder($restaurant, $settings, $input, $actor);
    }

    /**
     * Authoritative POS checkout: creates order, immutable item snapshots, split/single payments,
     * payment gateway transactions, and cash register ledger entries inside one DB transaction.
     *
     * @param  array<string, mixed>  $input
     * @return array{order: Order, receipt: array<string, mixed>, idempotent_replay: bool}
     */
    public function checkout(
        Restaurant $restaurant,
        array $input,
        User $cashier,
        ?string $idempotencyKey,
        Request $request
    ): array {
        $settings = $this->resolveSettings($restaurant);

        if (! empty($input['currency_code']) && mb_strtoupper((string) $input['currency_code']) !== mb_strtoupper($restaurant->currency_code)) {
            throw ValidationException::withMessages(['currency_code' => ['Currency mismatch: POS order must match restaurant currency '.$restaurant->currency_code.'.']]);
        }

        $orderType = OrderType::tryFrom((string) ($input['order_type'] ?? 'takeaway'));
        if (! $orderType || ! in_array($orderType, [OrderType::DINE_IN, OrderType::TAKEAWAY], true)) {
            throw ValidationException::withMessages(['order_type' => ['POS checkout supports dine_in and takeaway order types.']]);
        }

        if ($orderType === OrderType::DINE_IN && ! $settings->allow_dine_in) {
            throw ValidationException::withMessages(['order_type' => ['Dine-in ordering is currently disabled in restaurant settings.']]);
        }
        if ($orderType === OrderType::TAKEAWAY && ! $settings->allow_takeaway) {
            throw ValidationException::withMessages(['order_type' => ['Takeaway ordering is currently disabled in restaurant settings.']]);
        }

        $normalizedIdem = $idempotencyKey ? trim($idempotencyKey) : null;
        $payloadHash = $normalizedIdem ? $this->hashCheckoutIntent($restaurant->id, $orderType->value, $input) : null;

        if ($normalizedIdem) {
            $existing = Order::withoutGlobalScopes()
                ->with(['items', 'payments', 'statusHistory', 'table', 'cashier', 'restaurant'])
                ->where('restaurant_id', $restaurant->id)
                ->where('idempotency_key', $normalizedIdem)
                ->first();

            if ($existing) {
                if ($existing->idempotency_hash !== $payloadHash) {
                    abort(409, 'POS checkout idempotency key reused with conflicting payload.');
                }

                return [
                    'order' => $existing,
                    'receipt' => $this->buildReceiptPayload($existing),
                    'idempotent_replay' => true,
                ];
            }
        }

        return DB::transaction(function () use ($restaurant, $settings, $input, $orderType, $cashier, $normalizedIdem, $payloadHash, $request): array {
            if ($normalizedIdem) {
                $existing = Order::withoutGlobalScopes()
                    ->with(['items', 'payments', 'statusHistory', 'table', 'cashier', 'restaurant'])
                    ->where('restaurant_id', $restaurant->id)
                    ->where('idempotency_key', $normalizedIdem)
                    ->lockForUpdate()
                    ->first();

                if ($existing) {
                    if ($existing->idempotency_hash !== $payloadHash) {
                        abort(409, 'POS checkout idempotency key conflict.');
                    }

                    return [
                        'order' => $existing,
                        'receipt' => $this->buildReceiptPayload($existing),
                        'idempotent_replay' => true,
                    ];
                }
            }

            $session = $this->registers->resolveActiveSessionForCheckout(
                $restaurant,
                $settings,
                $cashier,
                $input['register_uuid'] ?? null,
                $input['register_session_uuid'] ?? null
            );

            // Validate dine-in table ownership and occupancy under row lock
            $table = null;
            if ($orderType === OrderType::DINE_IN) {
                $tableId = isset($input['table_id']) ? (int) $input['table_id'] : 0;
                if ($tableId <= 0) {
                    throw ValidationException::withMessages(['table_id' => ['An active restaurant table is required for dine-in POS orders.']]);
                }

                /** @var RestaurantTable|null $table */
                $table = RestaurantTable::withoutGlobalScopes()
                    ->where('restaurant_id', $restaurant->id)
                    ->whereNull('deleted_at')
                    ->lockForUpdate()
                    ->find($tableId);

                if (! $table || ! $table->is_active || $table->status === 'disabled') {
                    throw ValidationException::withMessages(['table_id' => ['Selected table is unavailable, disabled, or belongs to another restaurant.']]);
                }

                if ($table->status === 'reserved') {
                    throw ValidationException::withMessages(['table_id' => ['Selected table is currently reserved and cannot be assigned without releasing the reservation.']]);
                }

                $allowOccupied = (bool) ($input['allow_occupied_table'] ?? false);
                if ($table->status === 'occupied' && ! $allowOccupied) {
                    throw ValidationException::withMessages(['table_id' => ['Selected table is already occupied by an active party.']]);
                }
            }

            // Compute authoritative financial pricing
            $pricing = $this->financial->calculatePosOrder($restaurant, $settings, $input, $cashier);
            $totalMinor = (int) $pricing['total_minor'];

            $rawPayments = $input['payments'] ?? [];
            $collectLater = (bool) ($input['defer_payment'] ?? false);
            $paymentSum = 0;

            if (! is_array($rawPayments) || $rawPayments === []) {
                if (! $collectLater && ! $settings->pos_allow_partial_payment) {
                    throw ValidationException::withMessages(['payments' => ['At least one payment tender is required to complete POS checkout.']]);
                }
                $rawPayments = [];
            }

            foreach ($rawPayments as $pIdx => $pLine) {
                if (! empty($pLine['currency_code']) && mb_strtoupper((string) $pLine['currency_code']) !== mb_strtoupper($restaurant->currency_code)) {
                    throw ValidationException::withMessages(["payments.{$pIdx}.currency_code" => ['Payment currency must match order currency '.$restaurant->currency_code.'.']]);
                }
                $amt = (int) ($pLine['amount_minor'] ?? 0);
                if ($amt <= 0) {
                    throw ValidationException::withMessages(["payments.{$pIdx}.amount_minor" => ['Payment amount must be strictly positive.']]);
                }
                $paymentSum += $amt;
            }

            if ($paymentSum > $totalMinor) {
                throw ValidationException::withMessages([
                    'payments' => ['Sum of applied payment amounts cannot exceed order total; put excess cash tender in received_minor for change calculation.'],
                ]);
            }

            if (! $collectLater && $paymentSum < $totalMinor && ! $settings->pos_allow_partial_payment) {
                throw ValidationException::withMessages([
                    'payments' => ['Partial payments are disabled for this restaurant; full order total is required.'],
                ]);
            }

            if ($collectLater && ! $settings->pos_allow_partial_payment && $orderType !== OrderType::DINE_IN) {
                throw ValidationException::withMessages([
                    'payments' => ['Deferred/unpaid checkout is only permitted on dine-in tabs or when partial payment is enabled.'],
                ]);
            }

            if ($pricing['discount'] instanceof Discount) {
                /** @var Discount $discountModel */
                $discountModel = $pricing['discount'];
                $incremented = Discount::withoutGlobalScopes()
                    ->where('id', $discountModel->id)
                    ->where(function ($q): void {
                        $q->whereNull('usage_limit')->orWhereColumn('used_count', '<', 'usage_limit');
                    })
                    ->increment('used_count');

                if ($incremented !== 1) {
                    throw ValidationException::withMessages(['coupon_code' => ['Promo coupon has reached its usage limit.']]);
                }
            }

            // Resolve customer directory record if provided
            $customerName = trim(strip_tags((string) ($input['customer_name'] ?? '')));
            $customerPhone = isset($input['customer_phone']) ? trim((string) $input['customer_phone']) : null;
            $customerId = isset($input['customer_id']) ? (int) $input['customer_id'] : null;

            if ($customerId) {
                $existingCustomer = Customer::withoutGlobalScopes()
                    ->where('restaurant_id', $restaurant->id)
                    ->whereNull('deleted_at')
                    ->find($customerId);
                if (! $existingCustomer) {
                    throw ValidationException::withMessages(['customer_id' => ['Selected customer does not belong to this restaurant.']]);
                }
                $customerName = $customerName ?: $existingCustomer->name;
                $customerPhone = $customerPhone ?: $existingCustomer->phone;
                $existingCustomer->forceFill([
                    'orders_count' => (int) $existingCustomer->orders_count + 1,
                    'total_spent_minor' => (int) $existingCustomer->total_spent_minor + $totalMinor,
                    'last_order_at' => now(),
                ])->save();
            } elseif ($customerPhone) {
                $existingCustomer = Customer::withoutGlobalScopes()->firstOrCreate(
                    ['restaurant_id' => $restaurant->id, 'phone' => $customerPhone],
                    [
                        'name' => $customerName ?: 'POS Guest',
                        'preferred_locale' => $restaurant->default_locale ?? 'en',
                        'orders_count' => 0,
                        'total_spent_minor' => 0,
                    ]
                );
                if ($customerName) {
                    $existingCustomer->name = $customerName;
                }
                $existingCustomer->orders_count = (int) $existingCustomer->orders_count + 1;
                $existingCustomer->total_spent_minor = (int) $existingCustomer->total_spent_minor + $totalMinor;
                $existingCustomer->last_order_at = now();
                $existingCustomer->save();
                $customerId = $existingCustomer->id;
            }

            if ($orderType === OrderType::TAKEAWAY && $customerName === '' && ! $settings->pos_allow_takeaway_anonymous) {
                throw ValidationException::withMessages(['customer_name' => ['Customer name is required for takeaway orders in this restaurant.']]);
            }

            if ($customerName === '') {
                $customerName = $orderType === OrderType::DINE_IN ? 'Dine-in Guest' : 'Counter Guest';
            }

            $locale = in_array($input['locale'] ?? null, ['en', 'fr', 'ar'], true)
                ? (string) $input['locale']
                : ($restaurant->default_locale ?? 'en');

            $now = now();
            $this->stationService->ensureDefaultStation($restaurant);

            $tableLabelSnapshot = null;
            if ($table) {
                $tName = $table->name[$locale] ?? $table->name['en'] ?? $table->code;
                $tableLabelSnapshot = $table->code.' — '.$tName;
                if ($table->status === 'available') {
                    $table->forceFill(['status' => 'occupied'])->save();
                }
            }

            $primaryMethod = count($rawPayments) > 1
                ? 'split'
                : (count($rawPayments) === 1 ? (string) $rawPayments[0]['method'] : 'unpaid');

            $paymentStatus = match (true) {
                $paymentSum === 0 => PaymentStatus::UNPAID,
                $paymentSum >= $totalMinor => PaymentStatus::PAID,
                default => PaymentStatus::PENDING,
            };

            $orderNumber = $this->generatePosOrderNumber($restaurant, $settings);
            $trackingToken = bin2hex(random_bytes(32));

            $order = Order::create([
                'restaurant_id' => $restaurant->id,
                'customer_id' => $customerId,
                'table_id' => $table?->id,
                'discount_id' => $pricing['discount']?->id,
                'order_number' => $orderNumber,
                'tracking_token' => $trackingToken,
                'idempotency_key' => $normalizedIdem,
                'idempotency_hash' => $payloadHash,
                'order_type' => $orderType,
                'source' => 'pos',
                'status' => OrderStatus::ACCEPTED,
                'priority' => $input['priority'] ?? 'normal',
                'priority_score' => ($input['priority'] ?? 'normal') === 'urgent' ? 400 : ($orderType === OrderType::DINE_IN ? 115 : 100),
                'priority_reason' => ($input['priority'] ?? 'normal') === 'urgent' ? 'manual_urgent' : 'standard',
                'customer_name' => $customerName,
                'customer_phone' => $customerPhone ?: null,
                'table_label_snapshot' => $tableLabelSnapshot,
                'currency_code' => $pricing['currency_code'],
                'currency_minor_unit_snapshot' => $pricing['currency_minor_unit'],
                'tax_inclusive_snapshot' => $pricing['tax_inclusive'],
                'tax_rate_bps_snapshot' => $pricing['tax_rate_bps'],
                'service_charge_bps_snapshot' => $pricing['service_charge_bps'],
                'subtotal_minor' => $pricing['subtotal_minor'],
                'discount_minor' => $pricing['discount_minor'],
                'tax_minor' => $pricing['tax_minor'],
                'service_charge_minor' => $pricing['service_charge_minor'],
                'total_minor' => $totalMinor,
                'paid_minor' => 0,
                'refunded_minor' => 0,
                'change_due_minor' => 0,
                'payment_method' => $primaryMethod,
                'payment_status' => $paymentStatus,
                'customer_notes' => isset($input['customer_notes']) ? mb_substr(trim(strip_tags((string) $input['customer_notes'])), 0, 500) : null,
                'kitchen_notes' => isset($input['kitchen_notes']) ? mb_substr(trim(strip_tags((string) $input['kitchen_notes'])), 0, 500) : null,
                'estimated_prep_minutes' => $pricing['estimated_prep_minutes'],
                'kitchen_received_at' => $now,
                'accepted_at' => $now,
                'kds_updated_at' => $now,
                'handled_by' => $cashier->id,
                'cashier_id' => $cashier->id,
                'cash_register_id' => $session?->cash_register_id,
                'cash_register_session_id' => $session?->id,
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
                    'refunded_quantity' => 0,
                    'line_total_minor' => $line['line_total_minor'],
                    'refunded_minor' => 0,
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
                'to_status' => OrderStatus::ACCEPTED->value,
                'changed_by' => $cashier->id,
                'actor_type' => 'pos',
                'note' => 'POS order accepted at counter',
                'changed_at' => $now,
            ]);

            if ($rawPayments !== []) {
                $this->applyPaymentLines($order, $rawPayments, $cashier, $session, $normalizedIdem);
            }

            $this->notifications->notifyOrderCreated($order);

            $this->audit->recordAudit(
                'pos.order_checked_out',
                'restaurant_user',
                $cashier,
                $restaurant->id,
                Order::class,
                $order->id,
                null,
                [
                    'order_number' => $order->order_number,
                    'total_minor' => $totalMinor,
                    'paid_minor' => $paymentSum,
                    'payment_status' => $order->payment_status->value,
                ],
                $request
            );

            $freshOrder = $order->fresh(['items', 'payments', 'statusHistory', 'table', 'cashier', 'restaurant']);

            return [
                'order' => $freshOrder,
                'receipt' => $this->buildReceiptPayload($freshOrder),
                'idempotent_replay' => false,
            ];
        });
    }

    /**
     * Collects additional or full payment against an existing unpaid/partially-paid POS or dine-in order.
     *
     * @param  array<int, array<string, mixed>>  $rawPayments
     * @return array{order: Order, receipt: array<string, mixed>, idempotent_replay: bool}
     */
    public function collectOrderPayment(
        Order $order,
        array $rawPayments,
        User $cashier,
        ?string $registerRef,
        ?string $sessionRef,
        ?string $idempotencyKey,
        Request $request
    ): array {
        if ($rawPayments === []) {
            throw ValidationException::withMessages(['payments' => ['At least one payment tender is required.']]);
        }

        return DB::transaction(function () use ($order, $rawPayments, $cashier, $registerRef, $sessionRef, $idempotencyKey, $request): array {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::withoutGlobalScopes()
                ->where('restaurant_id', $order->restaurant_id)
                ->lockForUpdate()
                ->findOrFail($order->id);

            if (in_array($lockedOrder->status, [OrderStatus::CANCELLED, OrderStatus::REJECTED], true)) {
                throw ValidationException::withMessages(['order' => ['Cancelled or rejected orders cannot accept payments.']]);
            }

            if ($idempotencyKey) {
                $existingKey = Payment::withoutGlobalScopes()
                    ->where('restaurant_id', $lockedOrder->restaurant_id)
                    ->where('order_id', $lockedOrder->id)
                    ->where('idempotency_key', trim($idempotencyKey).'#0')
                    ->first();

                if ($existingKey) {
                    $fresh = $lockedOrder->fresh(['items', 'payments', 'statusHistory', 'table', 'cashier', 'restaurant']);

                    return ['order' => $fresh, 'receipt' => $this->buildReceiptPayload($fresh), 'idempotent_replay' => true];
                }
            }

            $remainingDue = max(0, (int) $lockedOrder->total_minor - (int) $lockedOrder->paid_minor);
            if ($remainingDue <= 0) {
                throw ValidationException::withMessages(['order' => ['Order balance is already fully paid.']]);
            }

            $sumRequested = 0;
            foreach ($rawPayments as $idx => $pLine) {
                if (! empty($pLine['currency_code']) && mb_strtoupper((string) $pLine['currency_code']) !== mb_strtoupper($lockedOrder->currency_code)) {
                    throw ValidationException::withMessages(["payments.{$idx}.currency_code" => ['Payment currency must match '.$lockedOrder->currency_code.'.']]);
                }
                $amt = (int) ($pLine['amount_minor'] ?? 0);
                if ($amt <= 0) {
                    throw ValidationException::withMessages(["payments.{$idx}.amount_minor" => ['Payment amount must be strictly positive.']]);
                }
                $sumRequested += $amt;
            }

            if ($sumRequested > $remainingDue) {
                throw ValidationException::withMessages([
                    'payments' => ['Payment sum exceeds remaining balance due ('.$remainingDue.' minor units).'],
                ]);
            }

            $restaurant = Restaurant::query()->findOrFail($lockedOrder->restaurant_id);
            $settings = $this->resolveSettings($restaurant);

            if ($sumRequested < $remainingDue && ! $settings->pos_allow_partial_payment) {
                throw ValidationException::withMessages([
                    'payments' => ['Partial payments are disabled for this restaurant; full remaining balance is required.'],
                ]);
            }

            $session = $this->registers->resolveActiveSessionForCheckout(
                $restaurant,
                $settings,
                $cashier,
                $registerRef,
                $sessionRef
            );

            $this->applyPaymentLines($lockedOrder, $rawPayments, $cashier, $session, $idempotencyKey ? trim($idempotencyKey) : null);

            $this->audit->recordAudit(
                'pos.payment_collected',
                'restaurant_user',
                $cashier,
                $restaurant->id,
                Order::class,
                $lockedOrder->id,
                null,
                ['collected_minor' => $sumRequested, 'paid_minor' => $lockedOrder->paid_minor],
                $request
            );

            $fresh = $lockedOrder->fresh(['items', 'payments', 'statusHistory', 'table', 'cashier', 'restaurant']);

            return ['order' => $fresh, 'receipt' => $this->buildReceiptPayload($fresh), 'idempotent_replay' => false];
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $rawPayments
     */
    private function applyPaymentLines(
        Order $order,
        array $rawPayments,
        User $cashier,
        ?CashRegisterSession $session,
        ?string $baseIdempotencyKey
    ): void {
        $totalPaidNow = 0;
        $totalChangeDue = (int) $order->change_due_minor;
        $now = now();

        foreach ($rawPayments as $idx => $pLine) {
            $method = (string) ($pLine['method'] ?? '');
            $gateway = $this->gateways->resolve($method);
            $captured = $gateway->captureForOrder($order, $pLine, $cashier, $session);

            if ($captured['affects_drawer'] && ! $session) {
                throw ValidationException::withMessages([
                    'register_session' => ['Cash tenders require an active open cash register shift session to maintain drawer balance.'],
                ]);
            }

            $lineIdem = $baseIdempotencyKey ? ($baseIdempotencyKey.'#'.$idx) : bin2hex(random_bytes(16));

            $payment = Payment::create([
                'restaurant_id' => $order->restaurant_id,
                'order_id' => $order->id,
                'cash_register_session_id' => $session?->id,
                'cashier_id' => $cashier->id,
                'provider' => $captured['provider'],
                'method' => $captured['method'],
                'status' => $captured['status'],
                'amount_minor' => $captured['amount_minor'],
                'received_minor' => $captured['received_minor'],
                'change_due_minor' => $captured['change_due_minor'],
                'refunded_minor' => 0,
                'currency_code' => $order->currency_code,
                'idempotency_key' => $lineIdem,
                'external_reference' => $captured['external_reference'],
                'notes' => $captured['notes'],
                'paid_at' => $now,
                'metadata' => $captured['metadata'],
            ]);

            PaymentTransaction::create([
                'restaurant_id' => $order->restaurant_id,
                'payment_id' => $payment->id,
                'provider' => $captured['provider'],
                'event_type' => 'capture',
                'external_event_id' => $lineIdem,
                'signature_valid' => true,
                'status' => 'processed',
                'amount_minor' => $captured['amount_minor'],
                'payload_sanitized' => [
                    'method' => $captured['method'],
                    'amount_minor' => $captured['amount_minor'],
                    'received_minor' => $captured['received_minor'],
                    'change_due_minor' => $captured['change_due_minor'],
                    'manual_settlement' => $gateway->isManualSettlement(),
                ],
                'processed_at' => $now,
            ]);

            if ($session) {
                $this->registers->appendOrderLedgerEntry(
                    session: $session,
                    type: 'sale',
                    paymentMethod: $captured['method'],
                    direction: 'in',
                    affectsDrawer: $captured['affects_drawer'],
                    amountMinor: $captured['amount_minor'],
                    orderId: $order->id,
                    paymentId: $payment->id,
                    refundId: null,
                    actor: $cashier,
                    reason: 'POS sale '.$order->order_number,
                    reference: $payment->uuid
                );
            }

            $totalPaidNow += $captured['amount_minor'];
            $totalChangeDue += $captured['change_due_minor'];
        }

        $newPaidMinor = (int) $order->paid_minor + $totalPaidNow;
        $newStatus = $newPaidMinor >= (int) $order->total_minor ? PaymentStatus::PAID : PaymentStatus::PENDING;

        $paymentCount = Payment::withoutGlobalScopes()->where('order_id', $order->id)->count();
        $methodLabel = $paymentCount > 1 ? 'split' : (string) $rawPayments[0]['method'];

        $order->forceFill([
            'paid_minor' => $newPaidMinor,
            'change_due_minor' => $totalChangeDue,
            'payment_method' => $methodLabel,
            'payment_status' => $newStatus,
            'cash_register_id' => $order->cash_register_id ?? $session?->cash_register_id,
            'cash_register_session_id' => $order->cash_register_session_id ?? $session?->id,
            'cashier_id' => $order->cashier_id ?? $cashier->id,
        ])->save();
    }

    /**
     * Builds the Phase 7 structured receipt payload & browser printable model.
     *
     * @return array<string, mixed>
     */
    public function buildReceiptPayload(Order $order): array
    {
        $order->loadMissing(['items', 'payments', 'table', 'cashier', 'restaurant']);
        $restaurant = $order->restaurant;

        return [
            'receipt_type' => 'pos_order_receipt',
            'restaurant' => [
                'uuid' => $restaurant?->uuid,
                'name' => $restaurant?->name,
                'address' => $restaurant?->address_line,
                'city' => $restaurant?->city,
                'phone' => $restaurant?->phone,
                'tax_id_number' => $restaurant?->tax_id_number,
                'commercial_register_number' => $restaurant?->commercial_register_number,
            ],
            'order_uuid' => $order->uuid,
            'order_number' => $order->order_number,
            'tracking_token' => $order->tracking_token,
            'created_at' => $order->created_at?->toIso8601String(),
            'cashier_name' => $order->cashier?->name ?? 'POS Cashier',
            'order_type' => $order->order_type?->value,
            'table_label' => $order->table_label_snapshot,
            'customer_name' => $order->customer_name,
            'currency_code' => $order->currency_code,
            'currency_minor_unit' => (int) ($order->currency_minor_unit_snapshot ?? $restaurant?->currency_minor_unit ?? 2),
            'subtotal_minor' => (int) $order->subtotal_minor,
            'discount_minor' => (int) $order->discount_minor,
            'tax_inclusive' => (bool) $order->tax_inclusive_snapshot,
            'tax_rate_bps' => (int) ($order->tax_rate_bps_snapshot ?? 0),
            'tax_minor' => (int) $order->tax_minor,
            'service_charge_bps' => (int) ($order->service_charge_bps_snapshot ?? 0),
            'service_charge_minor' => (int) $order->service_charge_minor,
            'total_minor' => (int) $order->total_minor,
            'paid_minor' => (int) $order->paid_minor,
            'remaining_minor' => max(0, (int) $order->total_minor - (int) $order->paid_minor),
            'change_due_minor' => (int) $order->change_due_minor,
            'refunded_minor' => (int) $order->refunded_minor,
            'payment_status' => $order->payment_status?->value,
            'items' => $order->items->map(fn (OrderItem $it) => [
                'id' => $it->id,
                'name' => $it->product_name_snapshot,
                'variation' => $it->variation_name_snapshot,
                'extras' => $it->extras_snapshot ?? [],
                'quantity' => (int) $it->quantity,
                'unit_price_minor' => (int) $it->unit_price_minor,
                'extras_unit_minor' => (int) $it->extras_unit_minor,
                'line_total_minor' => (int) $it->line_total_minor,
                'notes' => $it->notes,
            ])->values()->all(),
            'payments' => $order->payments->map(fn (Payment $p) => [
                'uuid' => $p->uuid,
                'method' => $p->method,
                'provider' => $p->provider,
                'status' => $p->status?->value,
                'amount_minor' => (int) $p->amount_minor,
                'received_minor' => (int) ($p->received_minor ?? $p->amount_minor),
                'change_due_minor' => (int) $p->change_due_minor,
                'refunded_minor' => (int) $p->refunded_minor,
                'external_reference' => $p->external_reference,
                'paid_at' => $p->paid_at?->toIso8601String(),
                'is_manual_settlement' => true,
            ])->values()->all(),
        ];
    }

    private function resolveSettings(Restaurant $restaurant): RestaurantSetting
    {
        return RestaurantSetting::withoutGlobalScopes()->firstOrCreate(
            ['restaurant_id' => $restaurant->id],
            ['order_prefix' => 'ORD', 'supported_locales' => ['ar', 'fr', 'en']]
        );
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function hashCheckoutIntent(int $restaurantId, string $orderType, array $input): string
    {
        $normalized = [
            'restaurant_id' => $restaurantId,
            'order_type' => $orderType,
            'table_id' => isset($input['table_id']) ? (int) $input['table_id'] : null,
            'coupon_code' => mb_strtolower(trim((string) ($input['coupon_code'] ?? ''))),
            'custom_discount_type' => (string) ($input['custom_discount_type'] ?? ''),
            'custom_discount_value' => (int) ($input['custom_discount_value'] ?? 0),
            'items' => array_map(fn ($l) => [
                'product_id' => (int) ($l['product_id'] ?? 0),
                'product_uuid' => (string) ($l['product_uuid'] ?? ''),
                'variation_id' => isset($l['variation_id']) ? (int) $l['variation_id'] : null,
                'quantity' => (int) ($l['quantity'] ?? 0),
                'extras' => is_array($l['extras'] ?? null) ? $l['extras'] : [],
            ], $input['items'] ?? []),
            'payments' => $input['payments'] ?? [],
        ];

        return hash('sha256', json_encode($normalized) ?: '');
    }

    private function generatePosOrderNumber(Restaurant $restaurant, RestaurantSetting $settings): string
    {
        $prefix = preg_replace('/[^A-Z0-9]/', '', mb_strtoupper($settings->order_prefix ?: 'POS')) ?: 'POS';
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
