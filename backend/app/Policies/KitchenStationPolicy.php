<?php

namespace App\Policies;

use App\Models\KitchenStation;
use App\Models\User;
use App\Support\TenantContext;

class KitchenStationPolicy
{
    public function viewAny(User $user): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();

        return $restaurant !== null && (
            $user->hasRestaurantPermission($restaurant, 'kitchen.stations.view')
            || $user->hasRestaurantPermission($restaurant, 'kitchen.stations.manage')
            || $user->hasRestaurantPermission($restaurant, 'kitchen.view')
        );
    }

    public function view(User $user, KitchenStation $station): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();
        if ($restaurant !== null && (int) $station->restaurant_id !== (int) $restaurant->id) {
            return false;
        }

        return $user->hasRestaurantPermission($station->restaurant_id, 'kitchen.stations.view')
            || $user->hasRestaurantPermission($station->restaurant_id, 'kitchen.stations.manage')
            || $user->hasRestaurantPermission($station->restaurant_id, 'kitchen.view');
    }

    public function create(User $user): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();

        return $restaurant !== null && (
            $user->hasRestaurantPermission($restaurant, 'kitchen.stations.manage')
            || $user->hasRestaurantPermission($restaurant, 'kitchen.manage')
        );
    }

    public function update(User $user, KitchenStation $station): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();
        if ($restaurant !== null && (int) $station->restaurant_id !== (int) $restaurant->id) {
            return false;
        }

        return $user->hasRestaurantPermission($station->restaurant_id, 'kitchen.stations.manage')
            || $user->hasRestaurantPermission($station->restaurant_id, 'kitchen.manage');
    }

    public function assign(User $user, KitchenStation $station): bool
    {
        return $this->update($user, $station);
    }

    public function delete(User $user, KitchenStation $station): bool
    {
        return $this->update($user, $station);
    }
}
