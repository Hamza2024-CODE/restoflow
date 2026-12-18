<?php

namespace App\Policies;

use App\Models\Category;
use App\Models\User;
use App\Support\TenantContext;

class CategoryPolicy
{
    public function viewAny(User $user): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();

        return $restaurant !== null && $user->hasRestaurantPermission($restaurant, 'catalog.manage');
    }

    public function view(User $user, Category $category): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();
        if ($restaurant !== null && (int) $category->restaurant_id !== (int) $restaurant->id) {
            return false;
        }

        return $user->hasRestaurantPermission($category->restaurant_id, 'catalog.manage');
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Category $category): bool
    {
        return $this->view($user, $category);
    }

    public function delete(User $user, Category $category): bool
    {
        return $this->view($user, $category);
    }
}
