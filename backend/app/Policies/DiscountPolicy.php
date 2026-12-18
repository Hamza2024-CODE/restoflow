<?php

namespace App\Policies;

use App\Models\Discount;
use App\Models\User;
use App\Support\TenantContext;

class DiscountPolicy
{
    public function viewAny(User $user): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();

        return $restaurant !== null && $user->hasRestaurantPermission($restaurant, 'discounts.manage');
    }

    public function view(User $user, Discount $discount): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();
        if ($restaurant !== null && (int) $discount->restaurant_id !== (int) $restaurant->id) {
            return false;
        }

        return $user->hasRestaurantPermission($discount->restaurant_id, 'discounts.manage');
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Discount $discount): bool
    {
        return $this->view($user, $discount);
    }

    public function delete(User $user, Discount $discount): bool
    {
        return $this->view($user, $discount);
    }
}
