<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\User;
use App\Support\TenantContext;

class OrderPolicy
{
    public function viewAny(User $user): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();

        return $restaurant !== null && (
            $user->hasRestaurantPermission($restaurant, 'orders.view')
            || $user->hasRestaurantPermission($restaurant, 'orders.manage')
            || $user->hasRestaurantPermission($restaurant, 'kitchen.view')
        );
    }

    public function view(User $user, Order $order): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();
        if ($restaurant !== null && (int) $order->restaurant_id !== (int) $restaurant->id) {
            return false;
        }

        return $user->hasRestaurantPermission($order->restaurant_id, 'orders.view')
            || $user->hasRestaurantPermission($order->restaurant_id, 'orders.manage')
            || $user->hasRestaurantPermission($order->restaurant_id, 'kitchen.view');
    }

    public function updateStatus(User $user, Order $order): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();
        if ($restaurant !== null && (int) $order->restaurant_id !== (int) $restaurant->id) {
            return false;
        }

        return $user->hasRestaurantPermission($order->restaurant_id, 'orders.manage')
            || $user->hasRestaurantPermission($order->restaurant_id, 'kitchen.update');
    }
}
