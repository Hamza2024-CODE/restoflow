<?php

namespace App\Policies;

use App\Models\CashRegister;
use App\Models\User;
use App\Support\TenantContext;

class CashRegisterPolicy
{
    public function viewAny(User $user): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();

        return $restaurant !== null && (
            $user->hasRestaurantPermission($restaurant, 'pos.registers.view')
            || $user->hasRestaurantPermission($restaurant, 'pos.registers.manage')
            || $user->hasRestaurantPermission($restaurant, 'pos.view')
        );
    }

    public function create(User $user): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();

        return $restaurant !== null && $user->hasRestaurantPermission($restaurant, 'pos.registers.manage');
    }

    public function update(User $user, CashRegister $register): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();
        if ($restaurant !== null && (int) $register->restaurant_id !== (int) $restaurant->id) {
            return false;
        }

        return $user->hasRestaurantPermission($register->restaurant_id, 'pos.registers.manage');
    }

    public function open(User $user, CashRegister $register): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();
        if ($restaurant !== null && (int) $register->restaurant_id !== (int) $restaurant->id) {
            return false;
        }

        return $user->hasRestaurantPermission($register->restaurant_id, 'pos.registers.open')
            || $user->hasRestaurantPermission($register->restaurant_id, 'pos.registers.manage');
    }

    public function close(User $user, CashRegister $register): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();
        if ($restaurant !== null && (int) $register->restaurant_id !== (int) $restaurant->id) {
            return false;
        }

        return $user->hasRestaurantPermission($register->restaurant_id, 'pos.registers.close')
            || $user->hasRestaurantPermission($register->restaurant_id, 'pos.registers.reconcile')
            || $user->hasRestaurantPermission($register->restaurant_id, 'pos.registers.manage');
    }
}
