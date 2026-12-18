<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Restaurant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Persists synchronous tenant-scoped notifications in the database table and
 * exposes clean integration boundaries for KDS polling, mobile push (FCM), or mail/SMS.
 */
class OrderNotificationService
{
    public function notifyOrderCreated(Order $order): void
    {
        $this->recordTenantNotification(
            restaurantId: $order->restaurant_id,
            type: 'App\\Notifications\\OrderCreatedNotification',
            data: [
                'order_uuid' => $order->uuid,
                'order_number' => $order->order_number,
                'order_type' => $order->order_type->value,
                'status' => $order->status->value,
                'table_label' => $order->table_label_snapshot,
                'total_minor' => $order->total_minor,
                'currency_code' => $order->currency_code,
            ]
        );
    }

    public function notifyOrderStatusChanged(Order $order, ?OrderStatus $fromStatus, OrderStatus $toStatus): void
    {
        $this->recordTenantNotification(
            restaurantId: $order->restaurant_id,
            type: 'App\\Notifications\\OrderStatusChangedNotification',
            data: [
                'order_uuid' => $order->uuid,
                'order_number' => $order->order_number,
                'from_status' => $fromStatus?->value,
                'to_status' => $toStatus->value,
                'table_label' => $order->table_label_snapshot,
            ]
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function recordTenantNotification(int $restaurantId, string $type, array $data): void
    {
        $now = now();

        DB::table('notifications')->insert([
            'id' => (string) Str::uuid(),
            'type' => $type,
            'notifiable_type' => Restaurant::class,
            'notifiable_id' => $restaurantId,
            'restaurant_id' => $restaurantId,
            'data' => json_encode($data, JSON_UNESCAPED_UNICODE),
            'read_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
}
