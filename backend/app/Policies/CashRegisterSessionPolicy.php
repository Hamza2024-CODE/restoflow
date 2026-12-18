<?php

namespace App\Policies;

use App\Models\CashRegisterSession;
use App\Models\User;
use App\Support\TenantContext;

class CashRegisterSessionPolicy
{
    public function view(User $user, CashRegisterSession $session): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();
        if ($restaurant !== null && (int) $session->restaurant_id !== (int) $restaurant->id) {
            return false;
        }

        return $user->hasRestaurantPermission($session->restaurant_id, 'pos.registers.view')
            || $user->hasRestaurantPermission($session->restaurant_id, 'pos.registers.manage')
            || $user->hasRestaurantPermission($session->restaurant_id, 'pos.reports.view');
    }

    public function recordMovement(User $user, CashRegisterSession $session): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();
        if ($restaurant !== null && (int) $session->restaurant_id !== (int) $restaurant->id) {
            return false;
        }

        if ($user->hasRestaurantPermission($session->restaurant_id, 'pos.registers.manage')
            || $user->hasRestaurantPermission($session->restaurant_id, 'pos.registers.reconcile')) {
            return true;
        }

        // Standard cashier can only move cash in their own open shift session
        return (int) $session->opened_by === (int) $user->id
            && $user->hasRestaurantPermission($session->restaurant_id, 'pos.sell');
    }

    public function closeSession(User $user, CashRegisterSession $session): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();
        if ($restaurant !== null && (int) $session->restaurant_id !== (int) $restaurant->id) {
            return false;
        }

        if ($user->hasRestaurantPermission($session->restaurant_id, 'pos.registers.reconcile')
            || $user->hasRestaurantPermission($session->restaurant_id, 'pos.registers.manage')) {
            return true;
        }

        // Enforce: a cashier must not close another employee's shift session unless explicitly authorized
        return (int) $session->opened_by === (int) $user->id
            && $user->hasRestaurantPermission($session->restaurant_id, 'pos.registers.close');
    }
}
