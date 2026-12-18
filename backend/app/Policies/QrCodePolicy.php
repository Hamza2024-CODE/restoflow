<?php

namespace App\Policies;

use App\Models\QrCode;
use App\Models\User;
use App\Support\TenantContext;

class QrCodePolicy
{
    public function viewAny(User $user): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();

        return $restaurant !== null && (
            $user->hasRestaurantPermission($restaurant, 'qr.view')
            || $user->hasRestaurantPermission($restaurant, 'qr.manage')
        );
    }

    public function view(User $user, QrCode $qrCode): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();
        if ($restaurant !== null && (int) $qrCode->restaurant_id !== (int) $restaurant->id) {
            return false;
        }

        return $user->hasRestaurantPermission($qrCode->restaurant_id, 'qr.view')
            || $user->hasRestaurantPermission($qrCode->restaurant_id, 'qr.manage');
    }

    public function create(User $user): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();

        return $restaurant !== null && $user->hasRestaurantPermission($restaurant, 'qr.manage');
    }

    public function update(User $user, QrCode $qrCode): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();
        if ($restaurant !== null && (int) $qrCode->restaurant_id !== (int) $restaurant->id) {
            return false;
        }

        return $user->hasRestaurantPermission($qrCode->restaurant_id, 'qr.manage');
    }
}
