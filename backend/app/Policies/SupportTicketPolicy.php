<?php

namespace App\Policies;

use App\Models\SupportTicket;
use App\Models\User;
use App\Support\TenantContext;

class SupportTicketPolicy
{
    public function viewAny(User $user): bool
    {
        if ($user->isPlatformDeveloper()) {
            return $user->hasPlatformPermission('developer.support.manage');
        }

        $restaurant = app(TenantContext::class)->restaurant();

        return $restaurant !== null && $user->hasRestaurantPermission($restaurant, 'support.manage');
    }

    public function view(User $user, SupportTicket $ticket): bool
    {
        if ($user->isPlatformDeveloper()) {
            return $user->hasPlatformPermission('developer.support.manage');
        }

        $restaurant = app(TenantContext::class)->restaurant();
        if ($restaurant === null || (int) $ticket->restaurant_id !== (int) $restaurant->id) {
            return false;
        }

        return $user->hasRestaurantPermission($restaurant, 'support.manage');
    }

    public function create(User $user): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();

        return $restaurant !== null && $user->hasRestaurantPermission($restaurant, 'support.manage');
    }

    public function reply(User $user, SupportTicket $ticket): bool
    {
        return $this->view($user, $ticket);
    }
}
