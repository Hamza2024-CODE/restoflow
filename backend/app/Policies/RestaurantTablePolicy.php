<?php

namespace App\Policies;

use App\Models\RestaurantTable;
use App\Models\User;
use App\Support\TenantContext;

class RestaurantTablePolicy
{
    public function viewAny(User $user): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();

        return $restaurant !== null && (
            $user->hasRestaurantPermission($restaurant, 'tables.view')
            || $user->hasRestaurantPermission($restaurant, 'tables.manage')
        );
    }

    public function view(User $user, RestaurantTable $table): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();
        if ($restaurant !== null && (int) $table->restaurant_id !== (int) $restaurant->id) {
            return false;
        }

        return $user->hasRestaurantPermission($table->restaurant_id, 'tables.view')
            || $user->hasRestaurantPermission($table->restaurant_id, 'tables.manage');
    }

    public function create(User $user): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();

        return $restaurant !== null && $user->hasRestaurantPermission($restaurant, 'tables.manage');
    }

    public function update(User $user, RestaurantTable $table): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();
        if ($restaurant !== null && (int) $table->restaurant_id !== (int) $restaurant->id) {
            return false;
        }

        return $user->hasRestaurantPermission($table->restaurant_id, 'tables.manage');
    }

    public function delete(User $user, RestaurantTable $table): bool
    {
        return $this->update($user, $table);
    }
}
