<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderLifecycleService
{
    public function __construct(
        private readonly SecurityAuditService $audit,
        private readonly OrderNotificationService $notifications,
    ) {}

    public function transition(
        Order $order,
        OrderStatus $nextStatus,
        User $actor,
        ?string $note = null,
        ?string $rejectionReason = null,
        ?Request $request = null,
        string $actorType = 'staff',
    ): Order {
        $currentStatus = $order->status;

        if (! $currentStatus->canTransitionTo($nextStatus)) {
            throw ValidationException::withMessages([
                'status' => ["Invalid order status transition from [{$currentStatus->value}] to [{$nextStatus->value}]."],
            ]);
        }

        if ($nextStatus === OrderStatus::REJECTED && empty(trim((string) $rejectionReason))) {
            throw ValidationException::withMessages([
                'rejection_reason' => ['A rejection reason is required when rejecting an order.'],
            ]);
        }

        return DB::transaction(function () use ($order, $currentStatus, $nextStatus, $actor, $note, $rejectionReason, $request, $actorType) {
            $now = now();
            $updates = [
                'status' => $nextStatus,
                'kds_updated_at' => $now,
                'handled_by' => $actor->id,
            ];

            match ($nextStatus) {
                OrderStatus::ACCEPTED => $updates['accepted_at'] = $order->accepted_at ?? $now,
                OrderStatus::PREPARING => $updates['preparing_at'] = $order->preparing_at ?? $now,
                OrderStatus::READY => $updates['ready_at'] = $order->ready_at ?? $now,
                OrderStatus::COMPLETED => $updates['completed_at'] = $order->completed_at ?? $now,
                OrderStatus::CANCELLED => $updates['cancelled_at'] = $order->cancelled_at ?? $now,
                OrderStatus::REJECTED => $updates['rejection_reason'] = trim(strip_tags((string) $rejectionReason)),
                default => null,
            };

            $order->forceFill($updates)->save();

            OrderStatusHistory::create([
                'restaurant_id' => $order->restaurant_id,
                'order_id' => $order->id,
                'from_status' => $currentStatus->value,
                'to_status' => $nextStatus->value,
                'changed_by' => $actor->id,
                'actor_type' => $actorType,
                'note' => $note ? mb_substr(trim(strip_tags($note)), 0, 500) : null,
                'changed_at' => now(),
            ]);

            $this->audit->recordAudit(
                'order.status_changed',
                'restaurant_user',
                $actor,
                $order->restaurant_id,
                Order::class,
                $order->id,
                ['status' => $currentStatus->value],
                ['status' => $nextStatus->value],
                $request
            );

            $this->notifications->notifyOrderStatusChanged($order, $currentStatus, $nextStatus);

            return $order->fresh(['items', 'statusHistory', 'table']);
        });
    }

    /**
     * Allows a guest holding a valid unguessable tracking_token to cancel ONLY while order is still pending.
     */
    public function cancelByGuest(string $trackingToken, ?string $reason = null): ?Order
    {
        if (! preg_match('/^[a-f0-9]{64}$/i', $trackingToken)) {
            return null;
        }

        $order = Order::withoutGlobalScopes()
            ->where('tracking_token', $trackingToken)
            ->first();

        if (! $order) {
            return null;
        }

        if ($order->status !== OrderStatus::PENDING) {
            throw ValidationException::withMessages([
                'status' => ['Only pending orders awaiting confirmation can be cancelled by the customer.'],
            ]);
        }

        return DB::transaction(function () use ($order, $reason) {
            $order->forceFill([
                'status' => OrderStatus::CANCELLED,
                'cancelled_at' => now(),
                'kds_updated_at' => now(),
                'rejection_reason' => $reason ? mb_substr(trim(strip_tags($reason)), 0, 250) : 'Cancelled by customer',
            ])->save();

            OrderStatusHistory::create([
                'restaurant_id' => $order->restaurant_id,
                'order_id' => $order->id,
                'from_status' => OrderStatus::PENDING->value,
                'to_status' => OrderStatus::CANCELLED->value,
                'changed_by' => null,
                'actor_type' => 'customer',
                'note' => $reason ? mb_substr(trim(strip_tags($reason)), 0, 250) : 'Cancelled by customer',
                'changed_at' => now(),
            ]);

            $this->notifications->notifyOrderStatusChanged($order, OrderStatus::PENDING, OrderStatus::CANCELLED);

            return $order->fresh(['items', 'statusHistory', 'table', 'restaurant']);
        });
    }
}
