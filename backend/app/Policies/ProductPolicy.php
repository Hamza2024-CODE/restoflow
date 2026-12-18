<?php

namespace App\Policies;

use App\Models\Product;
use App\Models\User;
use App\Support\TenantContext;

class ProductPolicy
{
    public function viewAny(User $user): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();

        return $restaurant !== null && $user->hasRestaurantPermission($restaurant, 'catalog.manage');
    }

    public function view(User $user, Product $product): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();
        if ($restaurant !== null && (int) $product->restaurant_id !== (int) $restaurant->id) {
            return false;
        }

        return $user->hasRestaurantPermission($product->restaurant_id, 'catalog.manage');
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Product $product): bool
    {
        return $this->view($user, $product);
    }

    public function delete(User $user, Product $product): bool
    {
        return $this->view($user, $product);
    }
}
