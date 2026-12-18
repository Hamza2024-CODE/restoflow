<?php

namespace App\Policies;

use App\Models\Subscription;
use App\Models\User;
use App\Support\TenantContext;

class SubscriptionPolicy
{
    public function viewOverview(User $user): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();

        return $restaurant !== null && (
            $user->hasRestaurantPermission($restaurant, 'billing.view')
            || $user->hasRestaurantPermission($restaurant, 'subscription.view')
        );
    }

    public function view(User $user, Subscription $subscription): bool
    {
        if ($user->isPlatformDeveloper()) {
            return $user->hasPlatformPermission('platform.billing.manage')
                || $user->hasPlatformPermission('developer.subscriptions.manage');
        }

        $restaurant = app(TenantContext::class)->restaurant();
        if ($restaurant !== null && (int) $subscription->restaurant_id !== (int) $restaurant->id) {
            return false;
        }

        return $user->hasRestaurantPermission($subscription->restaurant_id, 'billing.view')
            || $user->hasRestaurantPermission($subscription->restaurant_id, 'subscription.view');
    }

    public function subscribe(User $user): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();

        return $restaurant !== null && (
            $user->hasRestaurantPermission($restaurant, 'billing.subscribe')
            || $user->hasRestaurantPermission($restaurant, 'subscription.manage')
        );
    }

    public function changePlan(User $user, ?Subscription $subscription = null): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();
        if ($subscription !== null) {
            if ($restaurant !== null && (int) $subscription->restaurant_id !== (int) $restaurant->id) {
                return false;
            }

            return $user->hasRestaurantPermission($subscription->restaurant_id, 'billing.change_plan')
                || $user->hasRestaurantPermission($subscription->restaurant_id, 'subscription.manage');
        }

        return $restaurant !== null && (
            $user->hasRestaurantPermission($restaurant, 'billing.change_plan')
            || $user->hasRestaurantPermission($restaurant, 'subscription.manage')
        );
    }

    public function cancel(User $user, Subscription $subscription): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();
        if ($restaurant !== null && (int) $subscription->restaurant_id !== (int) $restaurant->id) {
            return false;
        }

        return $user->hasRestaurantPermission($subscription->restaurant_id, 'billing.cancel')
            || $user->hasRestaurantPermission($subscription->restaurant_id, 'subscription.manage');
    }

    public function viewPayments(User $user): bool
    {
        $restaurant = app(TenantContext::class)->restaurant();

        return $restaurant !== null && (
            $user->hasRestaurantPermission($restaurant, 'billing.payments.view')
            || $user->hasRestaurantPermission($restaurant, 'billing.view')
            || $user->hasRestaurantPermission($restaurant, 'subscription.view')
        );
    }
}
