<?php

namespace App\Policies;

use App\Models\SignageScreen;
use App\Models\User;
use App\Support\TenantContext;

class SignageScreenPolicy
{
    public function viewAny(User $user): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();

        return $restaurant !== null && (
            $user->hasRestaurantPermission($restaurant, 'signage.view')
            || $user->hasRestaurantPermission($restaurant, 'signage.manage')
            || $user->hasRestaurantPermission($restaurant, 'menu.manage')
        );
    }

    public function view(User $user, SignageScreen $screen): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();
        if ($restaurant !== null && (int) $screen->restaurant_id !== (int) $restaurant->id) {
            return false;
        }

        return $user->hasRestaurantPermission($screen->restaurant_id, 'signage.view')
            || $user->hasRestaurantPermission($screen->restaurant_id, 'signage.manage')
            || $user->hasRestaurantPermission($screen->restaurant_id, 'menu.manage');
    }

    public function manage(User $user, ?SignageScreen $screen = null): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();
        if ($screen !== null) {
            if ($restaurant !== null && (int) $screen->restaurant_id !== (int) $restaurant->id) {
                return false;
            }

            return $user->hasRestaurantPermission($screen->restaurant_id, 'signage.manage')
                || $user->hasRestaurantPermission($screen->restaurant_id, 'menu.manage');
        }

        return $restaurant !== null && (
            $user->hasRestaurantPermission($restaurant, 'signage.manage')
            || $user->hasRestaurantPermission($restaurant, 'menu.manage')
        );
    }
}
