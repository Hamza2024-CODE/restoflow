<?php

namespace App\Policies;

use App\Models\OrderItem;
use App\Models\User;
use App\Support\TenantContext;

class OrderItemPolicy
{
    public function update(User $user, OrderItem $item): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();
        if ($restaurant !== null && (int) $item->restaurant_id !== (int) $restaurant->id) {
            return false;
        }

        return $user->hasRestaurantPermission($item->restaurant_id, 'kitchen.items.update')
            || $user->hasRestaurantPermission($item->restaurant_id, 'kitchen.update')
            || $user->hasRestaurantPermission($item->restaurant_id, 'kitchen.manage');
    }

    public function reopen(User $user, OrderItem $item): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();
        if ($restaurant !== null && (int) $item->restaurant_id !== (int) $restaurant->id) {
            return false;
        }

        return $user->hasRestaurantPermission($item->restaurant_id, 'kitchen.manage');
    }
}
