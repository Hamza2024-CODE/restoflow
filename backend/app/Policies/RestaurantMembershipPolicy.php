<?php

namespace App\Policies;

use App\Models\RestaurantMembership;
use App\Models\User;
use App\Support\TenantContext;

class RestaurantMembershipPolicy
{
    public function viewAny(User $user): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();

        return $restaurant !== null && $user->hasRestaurantPermission($restaurant, 'restaurant.staff.manage');
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, RestaurantMembership $membership): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();
        if ($restaurant === null || (int) $membership->restaurant_id !== (int) $restaurant->id) {
            return false;
        }

        return $user->hasRestaurantPermission($restaurant, 'restaurant.staff.manage');
    }

    public function delete(User $user, RestaurantMembership $membership): bool
    {
        return $this->update($user, $membership);
    }
}
