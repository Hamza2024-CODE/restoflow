<?php

namespace App\Policies;

use App\Models\Menu;
use App\Models\User;
use App\Support\TenantContext;

class MenuPolicy
{
    public function viewAny(User $user): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();

        return $restaurant !== null && $user->hasRestaurantPermission($restaurant, 'menu.manage');
    }

    public function view(User $user, Menu $menu): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();

        if ($restaurant !== null && (int) $menu->restaurant_id !== (int) $restaurant->id) {
            return false;
        }

        return $user->hasRestaurantPermission($menu->restaurant_id, 'menu.manage');
    }

    public function create(User $user): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();

        return $restaurant !== null && $user->hasRestaurantPermission($restaurant, 'menu.manage');
    }

    public function update(User $user, Menu $menu): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();

        if ($restaurant !== null && (int) $menu->restaurant_id !== (int) $restaurant->id) {
            return false;
        }

        return $user->hasRestaurantPermission($menu->restaurant_id, 'menu.studio.edit');
    }

    public function publish(User $user, Menu $menu): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();

        if ($restaurant !== null && (int) $menu->restaurant_id !== (int) $restaurant->id) {
            return false;
        }

        return $user->hasRestaurantPermission($menu->restaurant_id, 'menu.publish');
    }

    public function delete(User $user, Menu $menu): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();

        if ($restaurant !== null && (int) $menu->restaurant_id !== (int) $restaurant->id) {
            return false;
        }

        return $user->hasRestaurantPermission($menu->restaurant_id, 'menu.manage');
    }
}
