<?php

namespace App\Policies;

use App\Models\PlatformInvoice;
use App\Models\User;
use App\Support\TenantContext;

class PlatformInvoicePolicy
{
    public function viewAny(User $user): bool
    {
        if ($user->isPlatformDeveloper()) {
            return $user->hasPlatformPermission('platform.billing.manage')
                || $user->hasPlatformPermission('developer.subscriptions.manage');
        }

        $restaurant = app(TenantContext::class)->restaurant();

        return $restaurant !== null && (
            $user->hasRestaurantPermission($restaurant, 'billing.invoices.view')
            || $user->hasRestaurantPermission($restaurant, 'billing.view')
            || $user->hasRestaurantPermission($restaurant, 'subscription.view')
        );
    }

    public function view(User $user, PlatformInvoice $invoice): bool
    {
        if ($user->isPlatformDeveloper()) {
            return $user->hasPlatformPermission('platform.billing.manage')
                || $user->hasPlatformPermission('developer.subscriptions.manage');
        }

        $restaurant = app(TenantContext::class)->restaurant();
        if ($restaurant !== null && (int) $invoice->restaurant_id !== (int) $restaurant->id) {
            return false;
        }

        return $user->hasRestaurantPermission($invoice->restaurant_id, 'billing.invoices.view')
            || $user->hasRestaurantPermission($invoice->restaurant_id, 'billing.view')
            || $user->hasRestaurantPermission($invoice->restaurant_id, 'subscription.view');
    }

    public function download(User $user, PlatformInvoice $invoice): bool
    {
        return $this->view($user, $invoice);
    }

    public function update(User $user, PlatformInvoice $invoice): bool
    {
        return false;
    }

    public function delete(User $user, PlatformInvoice $invoice): bool
    {
        return false;
    }
}
