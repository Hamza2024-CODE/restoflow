<?php

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Models\CashRegisterSession;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Models\PosRefund;
use App\Models\Restaurant;
use App\Models\RestaurantSetting;
use App\Models\User;
use App\Services\Payments\PaymentGatewayRegistry;
use App\Support\MoneyMath;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Controlled refund & compensating-ledger workflow.
 * Never mutates or deletes original orders, payments, or ledger rows.
 */
class PosRefundService
{
    public function __construct(
        private readonly PaymentGatewayRegistry $gateways,
        private readonly CashRegisterService $registers,
        private readonly SecurityAuditService $audit,
    ) {}

    /**
     * Initiates a full, partial, or item-level refund. Automatically completes if actor holds
     * `pos.refunds.approve` or restaurant policy allows self-refund without separate approval;
     * otherwise records a `pending_approval` refund awaiting manager authorization.
     *
     * @param  array<string, mixed>  $input
     * @return array{refund: PosRefund, idempotent_replay: bool}
     */
    public function createRefund(
        Order $order,
        array $input,
        User $actor,
        ?string $idempotencyKey,
        Request $request
    ): array {
        $idem = $idempotencyKey ? trim($idempotencyKey) : null;
        if ($idem) {
            $existing = PosRefund::withoutGlobalScopes()
                ->where('restaurant_id', $order->restaurant_id)
                ->where('idempotency_key', $idem)
                ->first();
            if ($existing) {
                if ((int) $existing->order_id !== (int) $order->id) {
                    abort(409, 'Refund idempotency key reused for a different order.');
                }

                return ['refund' => $existing->load(['order', 'payment', 'requester:id,name', 'approver:id,name']), 'idempotent_replay' => true];
            }
        }

        return DB::transaction(function () use ($order, $input, $actor, $idem, $request): array {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::withoutGlobalScopes()
                ->where('restaurant_id', $order->restaurant_id)
                ->lockForUpdate()
                ->findOrFail($order->id);

            if ($idem) {
                $existing = PosRefund::withoutGlobalScopes()
                    ->where('restaurant_id', $lockedOrder->restaurant_id)
                    ->where('idempotency_key', $idem)
                    ->lockForUpdate()
                    ->first();
                if ($existing) {
                    if ((int) $existing->order_id !== (int) $lockedOrder->id) {
                        abort(409, 'Refund idempotency conflict.');
                    }

                    return ['refund' => $existing->load(['order', 'payment', 'requester:id,name', 'approver:id,name']), 'idempotent_replay' => true];
                }
            }

            $refundableRemainingOrder = max(0, (int) $lockedOrder->paid_minor - (int) $lockedOrder->refunded_minor);
            if ($refundableRemainingOrder <= 0) {
                throw ValidationException::withMessages(['order' => ['No refundable captured balance remains on this order.']]);
            }

            // Include pending_approval amounts in reservation check so concurrent requests cannot exceed paid amount
            $pendingReservedMinor = (int) PosRefund::withoutGlobalScopes()
                ->where('order_id', $lockedOrder->id)
                ->where('status', 'pending_approval')
                ->sum('amount_minor');

            $availableBeforePending = max(0, $refundableRemainingOrder - $pendingReservedMinor);
            if ($availableBeforePending <= 0) {
                throw ValidationException::withMessages(['order' => ['Remaining refundable balance is already allocated to pending refund requests.']]);
            }

            $refundType = (string) ($input['refund_type'] ?? 'partial');
            if (! in_array($refundType, ['full', 'partial', 'item'], true)) {
                throw ValidationException::withMessages(['refund_type' => ['Unsupported refund type.']]);
            }

            // Select target captured payment
            /** @var Payment|null $targetPayment */
            $targetPayment = ! empty($input['payment_uuid'])
                ? Payment::withoutGlobalScopes()
                    ->where('restaurant_id', $lockedOrder->restaurant_id)
                    ->where('order_id', $lockedOrder->id)
                    ->where('uuid', (string) $input['payment_uuid'])
                    ->lockForUpdate()
                    ->first()
                : Payment::withoutGlobalScopes()
                    ->where('restaurant_id', $lockedOrder->restaurant_id)
                    ->where('order_id', $lockedOrder->id)
                    ->whereRaw('amount_minor > refunded_minor')
                    ->lockForUpdate()
                    ->orderBy('id')
                    ->first();

            if (! $targetPayment) {
                throw ValidationException::withMessages(['payment_uuid' => ['No eligible payment with remaining refundable funds found on this order.']]);
            }

            $paymentAvailable = max(0, (int) $targetPayment->amount_minor - (int) $targetPayment->refunded_minor);
            $itemsSnapshot = [];

            if ($refundType === 'full') {
                $amountMinor = min($availableBeforePending, $paymentAvailable);
            } elseif ($refundType === 'item') {
                $rawLines = $input['items'] ?? [];
                if (! is_array($rawLines) || $rawLines === []) {
                    throw ValidationException::withMessages(['items' => ['Item-level refund requires at least one order item.']]);
                }

                $computedItemsGross = 0;
                foreach ($rawLines as $idx => $line) {
                    $orderItemId = (int) ($line['order_item_id'] ?? 0);
                    $qty = (int) ($line['quantity'] ?? 0);

                    /** @var OrderItem|null $orderItem */
                    $orderItem = OrderItem::withoutGlobalScopes()
                        ->where('restaurant_id', $lockedOrder->restaurant_id)
                        ->where('order_id', $lockedOrder->id)
                        ->lockForUpdate()
                        ->find($orderItemId);

                    if (! $orderItem) {
                        throw ValidationException::withMessages(["items.{$idx}.order_item_id" => ['Order item does not belong to this order.']]);
                    }

                    $remainingQty = max(0, (int) $orderItem->quantity - (int) $orderItem->refunded_quantity);
                    if ($qty <= 0 || $qty > $remainingQty) {
                        throw ValidationException::withMessages(["items.{$idx}.quantity" => ["Only {$remainingQty} unit(s) remain refundable for this item."]]);
                    }

                    $unitGross = (int) $orderItem->unit_price_minor + (int) $orderItem->extras_unit_minor;
                    $lineMinor = $unitGross * $qty;
                    $computedItemsGross += $lineMinor;

                    $itemsSnapshot[] = [
                        'order_item_id' => $orderItem->id,
                        'quantity' => $qty,
                        'amount_minor' => $lineMinor,
                    ];
                }

                // Prorate discount/tax/service proportion cleanly to match captured net per item gross ratio
                $orderTotal = max(1, (int) $lockedOrder->total_minor);
                $orderSub = max(1, (int) $lockedOrder->subtotal_minor);
                $amountMinor = min(
                    $availableBeforePending,
                    $paymentAvailable,
                    MoneyMath::prorate($orderTotal, $computedItemsGross, $orderSub)
                );
            } else {
                $amountMinor = (int) ($input['amount_minor'] ?? 0);
                if ($amountMinor <= 0) {
                    throw ValidationException::withMessages(['amount_minor' => ['Refund amount must be strictly positive.']]);
                }
            }

            if ($amountMinor > $availableBeforePending || $amountMinor > $paymentAvailable) {
                throw ValidationException::withMessages([
                    'amount_minor' => ['Refund amount exceeds remaining captured balance on the payment or order.'],
                ]);
            }

            $taxReversedMinor = MoneyMath::prorate((int) $lockedOrder->tax_minor, $amountMinor, max(1, (int) $lockedOrder->total_minor));
            $serviceReversedMinor = MoneyMath::prorate((int) $lockedOrder->service_charge_minor, $amountMinor, max(1, (int) $lockedOrder->total_minor));

            $restaurant = Restaurant::query()->findOrFail($lockedOrder->restaurant_id);
            $settings = RestaurantSetting::withoutGlobalScopes()->firstOrCreate(
                ['restaurant_id' => $restaurant->id],
                ['order_prefix' => 'ORD', 'supported_locales' => ['ar', 'fr', 'en']]
            );

            $canApprove = $actor->hasRestaurantPermission($restaurant, 'pos.refunds.approve');
            $requiresApproval = (bool) ($settings->pos_refund_requires_approval ?? true);

            $session = null;
            if (! empty($input['register_session_uuid'])) {
                $session = CashRegisterSession::withoutGlobalScopes()
                    ->where('restaurant_id', $restaurant->id)
                    ->where('uuid', (string) $input['register_session_uuid'])
                    ->where('status', 'open')
                    ->first();
            } elseif ($lockedOrder->cash_register_session_id) {
                $session = CashRegisterSession::withoutGlobalScopes()
                    ->where('id', $lockedOrder->cash_register_session_id)
                    ->where('status', 'open')
                    ->first();
            } elseif ($canApprove && ! empty($input['allow_any_open_session'])) {
                $session = CashRegisterSession::withoutGlobalScopes()
                    ->where('restaurant_id', $restaurant->id)
                    ->where('status', 'open')
                    ->latest('id')
                    ->first();
            }

            $refundMethod = (string) ($input['payment_method'] ?? $targetPayment->method ?? 'cash');
            $now = now();

            $refund = PosRefund::create([
                'restaurant_id' => $restaurant->id,
                'order_id' => $lockedOrder->id,
                'payment_id' => $targetPayment->id,
                'cash_register_session_id' => $session?->id,
                'requested_by' => $actor->id,
                'refund_number' => $this->generateRefundNumber($restaurant),
                'status' => 'pending_approval',
                'refund_type' => $refundType,
                'payment_method' => $refundMethod,
                'currency_code' => $lockedOrder->currency_code,
                'amount_minor' => $amountMinor,
                'tax_reversed_minor' => $taxReversedMinor,
                'service_reversed_minor' => $serviceReversedMinor,
                'is_manual_settlement' => true,
                'reason' => mb_substr(trim(strip_tags((string) $input['reason'])), 0, 480),
                'items_snapshot' => $itemsSnapshot ?: null,
                'idempotency_key' => $idem,
            ]);

            if ($canApprove || ! $requiresApproval) {
                $this->settleRefundInternal($refund, $lockedOrder, $targetPayment, $session, $actor, $request);
            } else {
                $this->audit->recordAudit(
                    'pos.refund_requested',
                    'restaurant_user',
                    $actor,
                    $restaurant->id,
                    PosRefund::class,
                    $refund->id,
                    null,
                    ['order_number' => $lockedOrder->order_number, 'amount_minor' => $amountMinor, 'status' => 'pending_approval'],
                    $request
                );
            }

            return [
                'refund' => $refund->fresh(['order', 'payment', 'requester:id,name', 'approver:id,name']),
                'idempotent_replay' => false,
            ];
        });
    }

    public function approveRefund(PosRefund $refund, User $approver, ?string $sessionUuid, Request $request): PosRefund
    {
        return DB::transaction(function () use ($refund, $approver, $sessionUuid, $request): PosRefund {
            /** @var PosRefund $lockedRefund */
            $lockedRefund = PosRefund::withoutGlobalScopes()
                ->where('restaurant_id', $refund->restaurant_id)
                ->lockForUpdate()
                ->findOrFail($refund->id);

            if ($lockedRefund->status !== 'pending_approval') {
                abort(409, 'This refund request has already been processed.');
            }

            /** @var Order $lockedOrder */
            $lockedOrder = Order::withoutGlobalScopes()
                ->where('restaurant_id', $lockedRefund->restaurant_id)
                ->lockForUpdate()
                ->findOrFail($lockedRefund->order_id);

            /** @var Payment $lockedPayment */
            $lockedPayment = Payment::withoutGlobalScopes()
                ->where('restaurant_id', $lockedRefund->restaurant_id)
                ->where('id', $lockedRefund->payment_id)
                ->lockForUpdate()
                ->findOrFail($lockedRefund->payment_id);

            $session = null;
            if ($sessionUuid) {
                $session = CashRegisterSession::withoutGlobalScopes()
                    ->where('restaurant_id', $lockedRefund->restaurant_id)
                    ->where('uuid', $sessionUuid)
                    ->where('status', 'open')
                    ->first();
            } elseif ($lockedRefund->cash_register_session_id) {
                $session = CashRegisterSession::withoutGlobalScopes()
                    ->where('id', $lockedRefund->cash_register_session_id)
                    ->where('status', 'open')
                    ->first();
            }

            if (! $session && $lockedRefund->payment_method === 'cash') {
                $session = CashRegisterSession::withoutGlobalScopes()
                    ->where('restaurant_id', $lockedRefund->restaurant_id)
                    ->where('status', 'open')
                    ->latest('id')
                    ->first();
            }

            $this->settleRefundInternal($lockedRefund, $lockedOrder, $lockedPayment, $session, $approver, $request);

            return $lockedRefund->fresh(['order', 'payment', 'requester:id,name', 'approver:id,name']);
        });
    }

    private function settleRefundInternal(
        PosRefund $refund,
        Order $order,
        Payment $payment,
        ?CashRegisterSession $session,
        User $actor,
        Request $request
    ): void {
        $amountMinor = (int) $refund->amount_minor;
        $paymentRemaining = max(0, (int) $payment->amount_minor - (int) $payment->refunded_minor);
        $orderRemaining = max(0, (int) $order->paid_minor - (int) $order->refunded_minor);

        if ($amountMinor > $paymentRemaining || $amountMinor > $orderRemaining) {
            throw ValidationException::withMessages([
                'amount_minor' => ['Insufficient unrefunded balance on payment or order to complete refund.'],
            ]);
        }

        $gateway = $this->gateways->resolve($refund->payment_method);
        $gatewayResult = $gateway->refundPayment($payment, $amountMinor, $refund->reason, $actor);

        $now = now();
        $refund->forceFill([
            'status' => 'completed',
            'cash_register_session_id' => $session?->id ?? $refund->cash_register_session_id,
            'approved_by' => $actor->id,
            'processed_by' => $actor->id,
            'is_manual_settlement' => $gatewayResult['is_manual_settlement'],
            'approved_at' => $now,
            'processed_at' => $now,
        ])->save();

        // Update item refunded tracking if item-level snapshot exists
        if (is_array($refund->items_snapshot)) {
            foreach ($refund->items_snapshot as $snap) {
                $item = OrderItem::withoutGlobalScopes()
                    ->where('order_id', $order->id)
                    ->lockForUpdate()
                    ->find((int) $snap['order_item_id']);
                if ($item) {
                    $item->forceFill([
                        'refunded_quantity' => min((int) $item->quantity, (int) $item->refunded_quantity + (int) $snap['quantity']),
                        'refunded_minor' => min((int) $item->line_total_minor, (int) $item->refunded_minor + (int) $snap['amount_minor']),
                    ])->save();
                }
            }
        }

        $newPaymentRefunded = (int) $payment->refunded_minor + $amountMinor;
        $payment->forceFill([
            'refunded_minor' => $newPaymentRefunded,
            'status' => $newPaymentRefunded >= (int) $payment->amount_minor
                ? PaymentStatus::REFUNDED
                : PaymentStatus::PARTIALLY_REFUNDED,
        ])->save();

        $newOrderRefunded = (int) $order->refunded_minor + $amountMinor;
        $order->forceFill([
            'refunded_minor' => $newOrderRefunded,
            'payment_status' => $newOrderRefunded >= (int) $order->paid_minor
                ? PaymentStatus::REFUNDED
                : PaymentStatus::PARTIALLY_REFUNDED,
        ])->save();

        PaymentTransaction::create([
            'restaurant_id' => $order->restaurant_id,
            'payment_id' => $payment->id,
            'provider' => $gatewayResult['provider'],
            'event_type' => 'refund',
            'external_event_id' => $refund->uuid,
            'signature_valid' => true,
            'status' => 'processed',
            'amount_minor' => $amountMinor,
            'payload_sanitized' => $gatewayResult['metadata'],
            'processed_at' => $now,
        ]);

        if ($session) {
            $this->registers->appendOrderLedgerEntry(
                session: $session,
                type: 'refund',
                paymentMethod: $refund->payment_method,
                direction: 'out',
                affectsDrawer: $gatewayResult['affects_drawer'],
                amountMinor: $amountMinor,
                orderId: $order->id,
                paymentId: $payment->id,
                refundId: $refund->id,
                actor: $actor,
                reason: 'Refund '.$refund->refund_number.': '.$refund->reason,
                reference: $refund->uuid
            );
        } elseif ($refund->payment_method === 'cash') {
            throw ValidationException::withMessages([
                'register_session_uuid' => ['Cash refunds require an open cash register shift session to update the drawer balance.'],
            ]);
        }

        $this->audit->recordAudit(
            'pos.refund_completed',
            'restaurant_user',
            $actor,
            $order->restaurant_id,
            PosRefund::class,
            $refund->id,
            null,
            [
                'refund_number' => $refund->refund_number,
                'order_number' => $order->order_number,
                'amount_minor' => $amountMinor,
                'manual_settlement' => $refund->is_manual_settlement,
            ],
            $request
        );
    }

    private function generateRefundNumber(Restaurant $restaurant): string
    {
        $seq = PosRefund::withoutGlobalScopes()->where('restaurant_id', $restaurant->id)->count() + 1;
        do {
            $candidate = sprintf('RFD-%s-%04d', now()->format('ymd'), $seq++);
        } while (PosRefund::withoutGlobalScopes()->where('restaurant_id', $restaurant->id)->where('refund_number', $candidate)->exists());

        return $candidate;
    }
}
