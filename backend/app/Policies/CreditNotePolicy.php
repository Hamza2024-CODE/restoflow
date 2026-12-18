<?php

namespace App\Policies;

use App\Models\CreditNote;
use App\Models\User;
use App\Support\TenantContext;

class CreditNotePolicy
{
    public function viewAny(User $user): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();

        return $restaurant !== null && $user->hasRestaurantPermission($restaurant, 'invoices.view');
    }

    public function view(User $user, CreditNote $creditNote): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();
        if ($restaurant !== null && (int) $creditNote->restaurant_id !== (int) $restaurant->id) {
            return false;
        }

        return $user->hasRestaurantPermission($creditNote->restaurant_id, 'invoices.view');
    }

    public function create(User $user): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();

        return $restaurant !== null && (
            $user->hasRestaurantPermission($restaurant, 'invoices.credit_notes.create')
            || $user->hasRestaurantPermission($restaurant, 'invoices.credit_notes.approve')
        );
    }

    public function approve(User $user, ?CreditNote $creditNote = null): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();
        if ($creditNote !== null) {
            if ($restaurant !== null && (int) $creditNote->restaurant_id !== (int) $restaurant->id) {
                return false;
            }

            return $user->hasRestaurantPermission($creditNote->restaurant_id, 'invoices.credit_notes.approve');
        }

        return $restaurant !== null && $user->hasRestaurantPermission($restaurant, 'invoices.credit_notes.approve');
    }

    public function download(User $user, CreditNote $creditNote): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();
        if ($restaurant !== null && (int) $creditNote->restaurant_id !== (int) $restaurant->id) {
            return false;
        }

        return $user->hasRestaurantPermission($creditNote->restaurant_id, 'invoices.download')
            || $user->hasRestaurantPermission($creditNote->restaurant_id, 'invoices.print')
            || $user->hasRestaurantPermission($creditNote->restaurant_id, 'invoices.view');
    }

    public function update(User $user, CreditNote $creditNote): bool
    {
        return false;
    }

    public function delete(User $user, CreditNote $creditNote): bool
    {
        return false;
    }
}
