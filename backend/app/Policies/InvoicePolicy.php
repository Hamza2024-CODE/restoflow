<?php

namespace App\Policies;

use App\Models\Invoice;
use App\Models\User;
use App\Support\TenantContext;

class InvoicePolicy
{
    public function viewAny(User $user): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();

        return $restaurant !== null && $user->hasRestaurantPermission($restaurant, 'invoices.view');
    }

    public function view(User $user, Invoice $invoice): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();
        if ($restaurant !== null && (int) $invoice->restaurant_id !== (int) $restaurant->id) {
            return false;
        }

        return $user->hasRestaurantPermission($invoice->restaurant_id, 'invoices.view');
    }

    public function issue(User $user): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();

        return $restaurant !== null && (
            $user->hasRestaurantPermission($restaurant, 'invoices.issue')
            || $user->hasRestaurantPermission($restaurant, 'pos.sell')
        );
    }

    public function download(User $user, Invoice $invoice): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();
        if ($restaurant !== null && (int) $invoice->restaurant_id !== (int) $restaurant->id) {
            return false;
        }

        return $user->hasRestaurantPermission($invoice->restaurant_id, 'invoices.download')
            || $user->hasRestaurantPermission($invoice->restaurant_id, 'invoices.print')
            || $user->hasRestaurantPermission($invoice->restaurant_id, 'invoices.view');
    }

    public function print(User $user, Invoice $invoice): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();
        if ($restaurant !== null && (int) $invoice->restaurant_id !== (int) $restaurant->id) {
            return false;
        }

        return $user->hasRestaurantPermission($invoice->restaurant_id, 'invoices.print')
            || $user->hasRestaurantPermission($invoice->restaurant_id, 'invoices.download');
    }

    public function update(User $user, Invoice $invoice): bool
    {
        return false;
    }

    public function delete(User $user, Invoice $invoice): bool
    {
        return false;
    }
}
