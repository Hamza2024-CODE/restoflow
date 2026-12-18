<?php

namespace App\Services;

use App\Enums\MembershipStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Category;
use App\Models\Menu;
use App\Models\MenuTheme;
use App\Models\Plan;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\RestaurantMembership;
use App\Models\RestaurantTable;
use Illuminate\Validation\ValidationException;

class PlanQuotaService
{
    public function hasValidSubscription(Restaurant $restaurant, bool $allowMissingOrPendingTrial = false): bool
    {
        $validActive = $restaurant->activeSubscription()->first();
        if ($validActive !== null) {
            return $validActive->isCurrentlyValid();
        }

        if (! $allowMissingOrPendingTrial) {
            return false;
        }

        $latest = $restaurant->subscriptions()->latest('id')->first();
        if ($latest === null) {
            return true;
        }

        return $latest->status === SubscriptionStatus::PENDING && $latest->billing_cycle === 'trial';
    }

    public function assertSubscriptionAllowsMutations(Restaurant $restaurant): void
    {
        if (! $this->hasValidSubscription($restaurant, allowMissingOrPendingTrial: true)) {
            throw ValidationException::withMessages([
                'subscription' => ['Your restaurant subscription is expired, suspended, or cancelled.'],
            ]);
        }
    }

    /**
     * Resolves active plan limits from the restaurant's active subscription or falls back to free_trial limits.
     *
     * @return array<string, int>
     */
    public function resolveLimits(Restaurant $restaurant): array
    {
        $sub = $restaurant->activeSubscription()->with('plan')->first();
        if ($sub) {
            $snapshot = $sub->plan_snapshot ?? [];
            $plan = $sub->plan;

            return [
                'max_menus' => (int) ($snapshot['max_menus'] ?? $plan?->max_menus ?? 1),
                'max_products' => (int) ($snapshot['max_products'] ?? $plan?->max_products ?? 25),
                'max_staff' => (int) ($snapshot['max_staff'] ?? $plan?->max_staff ?? 3),
                'max_tables' => (int) ($snapshot['max_tables'] ?? $plan?->max_tables ?? 8),
            ];
        }

        $trial = Plan::query()->where('code', 'free_trial')->first();

        return [
            'max_menus' => (int) ($trial?->max_menus ?? 1),
            'max_products' => (int) ($trial?->max_products ?? 25),
            'max_staff' => (int) ($trial?->max_staff ?? 3),
            'max_tables' => (int) ($trial?->max_tables ?? 8),
        ];
    }

    /**
     * @return array<string, int>
     */
    public function currentUsage(Restaurant $restaurant): array
    {
        return [
            'menus' => Menu::withoutGlobalScopes()->where('restaurant_id', $restaurant->id)->whereNull('deleted_at')->count(),
            'categories' => Category::withoutGlobalScopes()->where('restaurant_id', $restaurant->id)->whereNull('deleted_at')->count(),
            'products' => Product::withoutGlobalScopes()->where('restaurant_id', $restaurant->id)->whereNull('deleted_at')->count(),
            'staff' => RestaurantMembership::query()
                ->where('restaurant_id', $restaurant->id)
                ->where('status', '!=', MembershipStatus::SUSPENDED->value)
                ->count(),
            'tables' => RestaurantTable::withoutGlobalScopes()->where('restaurant_id', $restaurant->id)->whereNull('deleted_at')->count(),
        ];
    }

    public function assertCanAddProduct(Restaurant $restaurant): void
    {
        $this->assertSubscriptionAllowsMutations($restaurant);

        $limits = $this->resolveLimits($restaurant);
        $usage = $this->currentUsage($restaurant);

        if ($usage['products'] >= $limits['max_products']) {
            throw ValidationException::withMessages([
                'quota' => ["Product limit reached ({$limits['max_products']}) for your current subscription plan."],
            ]);
        }
    }

    public function assertCanAddStaff(Restaurant $restaurant): void
    {
        $this->assertSubscriptionAllowsMutations($restaurant);

        $limits = $this->resolveLimits($restaurant);
        $usage = $this->currentUsage($restaurant);

        if ($usage['staff'] >= $limits['max_staff']) {
            throw ValidationException::withMessages([
                'quota' => ["Staff limit reached ({$limits['max_staff']}) for your current subscription plan."],
            ]);
        }
    }

    public function assertCanAddMenu(Restaurant $restaurant): void
    {
        $this->assertSubscriptionAllowsMutations($restaurant);

        $limits = $this->resolveLimits($restaurant);
        $usage = $this->currentUsage($restaurant);

        if ($usage['menus'] >= $limits['max_menus']) {
            throw ValidationException::withMessages([
                'quota' => ["Menu limit reached ({$limits['max_menus']}) for your current subscription plan."],
            ]);
        }
    }

    public function assertCanAddTable(Restaurant $restaurant): void
    {
        $this->assertSubscriptionAllowsMutations($restaurant);

        $limits = $this->resolveLimits($restaurant);
        $usage = $this->currentUsage($restaurant);

        if ($usage['tables'] >= $limits['max_tables']) {
            throw ValidationException::withMessages([
                'quota' => ["Table limit reached ({$limits['max_tables']}) for your current subscription plan."],
            ]);
        }
    }

    public function assertCanUseTheme(Restaurant $restaurant, MenuTheme $theme): void
    {
        $tier = $theme->default_schema['tier'] ?? 'standard';
        if ($tier !== 'pro') {
            return;
        }

        $sub = $restaurant->activeSubscription()->with('plan')->first();
        $features = $sub?->plan?->features ?? [];
        if (! ($features['menu_studio_pro'] ?? false)) {
            throw ValidationException::withMessages([
                'theme_id' => ["Theme [{$theme->code}] requires a Professional or Enterprise subscription plan."],
            ]);
        }
    }
}
