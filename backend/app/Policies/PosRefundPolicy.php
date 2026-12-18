<?php

namespace App\Policies;

use App\Models\PosRefund;
use App\Models\User;
use App\Support\TenantContext;

class PosRefundPolicy
{
    public function viewAny(User $user): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();

        return $restaurant !== null && (
            $user->hasRestaurantPermission($restaurant, 'pos.refunds.create')
            || $user->hasRestaurantPermission($restaurant, 'pos.refunds.approve')
            || $user->hasRestaurantPermission($restaurant, 'pos.payments.view')
            || $user->hasRestaurantPermission($restaurant, 'pos.reports.view')
        );
    }

    public function create(User $user): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();

        return $restaurant !== null && (
            $user->hasRestaurantPermission($restaurant, 'pos.refunds.create')
            || $user->hasRestaurantPermission($restaurant, 'pos.refunds.approve')
            || $user->hasRestaurantPermission($restaurant, 'payments.manage')
        );
    }

    public function approve(User $user, PosRefund $refund): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();
        if ($restaurant !== null && (int) $refund->restaurant_id !== (int) $restaurant->id) {
            return false;
        }

        return $user->hasRestaurantPermission($refund->restaurant_id, 'pos.refunds.approve');
    }
}
