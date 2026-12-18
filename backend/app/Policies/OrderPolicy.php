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

    public function viewKitchen(User $user): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();

        return $restaurant !== null && (
            $user->hasRestaurantPermission($restaurant, 'kitchen.view')
            || $user->hasRestaurantPermission($restaurant, 'kitchen.orders.view')
            || $user->hasRestaurantPermission($restaurant, 'kitchen.manage')
        );
    }

    public function viewMetrics(User $user): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();

        return $restaurant !== null && (
            $user->hasRestaurantPermission($restaurant, 'kitchen.metrics.view')
            || $user->hasRestaurantPermission($restaurant, 'kitchen.manage')
            || $user->hasRestaurantPermission($restaurant, 'reports.view')
        );
    }

    public function updateKitchenOrder(User $user, Order $order): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();
        if ($restaurant !== null && (int) $order->restaurant_id !== (int) $restaurant->id) {
            return false;
        }

        return $user->hasRestaurantPermission($order->restaurant_id, 'kitchen.orders.update')
            || $user->hasRestaurantPermission($order->restaurant_id, 'kitchen.update')
            || $user->hasRestaurantPermission($order->restaurant_id, 'kitchen.manage');
    }

    public function cancelKitchenOrder(User $user, Order $order): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();
        if ($restaurant !== null && (int) $order->restaurant_id !== (int) $restaurant->id) {
            return false;
        }

        return $user->hasRestaurantPermission($order->restaurant_id, 'kitchen.manage');
    }

    public function viewPos(User $user): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();

        return $restaurant !== null && (
            $user->hasRestaurantPermission($restaurant, 'pos.view')
            || $user->hasRestaurantPermission($restaurant, 'pos.sell')
            || $user->hasRestaurantPermission($restaurant, 'pos.payments.view')
        );
    }

    public function sellPos(User $user): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();

        return $restaurant !== null && $user->hasRestaurantPermission($restaurant, 'pos.sell');
    }

    public function collectPosPayment(User $user, Order $order): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();
        if ($restaurant !== null && (int) $order->restaurant_id !== (int) $restaurant->id) {
            return false;
        }

        return $user->hasRestaurantPermission($order->restaurant_id, 'pos.sell')
            || $user->hasRestaurantPermission($order->restaurant_id, 'payments.manage');
    }

    public function viewPosReports(User $user): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();

        return $restaurant !== null && (
            $user->hasRestaurantPermission($restaurant, 'pos.reports.view')
            || $user->hasRestaurantPermission($restaurant, 'reports.view')
        );
    }
}
