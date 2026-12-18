<?php

namespace App\Policies;

use App\Models\Restaurant;
use App\Models\User;

class RestaurantPolicy
{
    public function view(User $user, Restaurant $restaurant): bool
    {
        if ($user->isPlatformDeveloper()) {
            return $user->hasPlatformPermission('developer.restaurants.view')
                || $user->hasPlatformPermission('developer.restaurants.manage');
        }

        return $user->activeMembershipFor($restaurant) !== null;
    }

    public function update(User $user, Restaurant $restaurant): bool
    {
        return $user->hasRestaurantPermission($restaurant, 'restaurant.profile.manage');
    }

    public function manageSettings(User $user, Restaurant $restaurant): bool
    {
        return $user->hasRestaurantPermission($restaurant, 'restaurant.settings.manage');
    }

    public function manageStaff(User $user, Restaurant $restaurant): bool
    {
        return $user->hasRestaurantPermission($restaurant, 'restaurant.staff.manage');
    }

    public function approveOrSuspend(User $user): bool
    {
        return $user->hasPlatformPermission('developer.restaurants.manage');
    }
}
