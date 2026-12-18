<?php

namespace App\Policies;

use App\Models\AuditLog;
use App\Models\User;
use App\Support\TenantContext;

class AuditLogPolicy
{
    public function viewAny(User $user): bool
    {
        if ($user->isPlatformDeveloper()) {
            return $user->hasPlatformPermission('developer.audit.view');
        }

        $restaurant = app(TenantContext::class)->restaurant();

        return $restaurant !== null && $user->hasRestaurantPermission($restaurant, 'restaurant.audit.view');
    }

    public function view(User $user, AuditLog $auditLog): bool
    {
        if ($user->isPlatformDeveloper()) {
            return $user->hasPlatformPermission('developer.audit.view');
        }

        $restaurant = app(TenantContext::class)->restaurant();
        if ($restaurant === null || (int) $auditLog->restaurant_id !== (int) $restaurant->id) {
            return false;
        }

        return $user->hasRestaurantPermission($restaurant, 'restaurant.audit.view');
    }

    public function update(User $user, AuditLog $auditLog): bool
    {
        return false; // Immutable audit logs
    }

    public function delete(User $user, AuditLog $auditLog): bool
    {
        return false; // Immutable audit logs
    }
}
