<?php

namespace Tests\Feature\Billing;

use App\Models\BillingCycle;
use App\Models\Plan;
use App\Models\Restaurant;
use App\Services\SubscriptionBillingService;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SubscriptionConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_duplicate_cycle_creation_returns_existing_cycle_and_single_platform_invoice(): void
    {
        $this->seed(DatabaseSeeder::class);
        $restaurant = Restaurant::query()->where('slug', 'dar-el-yasmine')->firstOrFail();
        $plan = Plan::query()->where('code', 'basic')->firstOrFail();
        $billing = app(SubscriptionBillingService::class);

        $res = $billing->subscribe($restaurant, $plan, 'monthly', 'sandbox_test');
        $sub = $res['subscription'];
        $start = CarbonImmutable::parse('2026-06-01');
        $end = CarbonImmutable::parse('2026-07-01');

        $first = $billing->createCycleAndPlatformInvoice($sub, $restaurant, $plan, $start, $end, 390000);
        $second = $billing->createCycleAndPlatformInvoice($sub, $restaurant, $plan, $start, $end, 390000);

        $this->assertSame($first['cycle']->id, $second['cycle']->id);
        $this->assertSame($first['invoice']->id, $second['invoice']->id);
        $this->assertSame(
            1,
            BillingCycle::withoutGlobalScopes()
                ->where('subscription_id', $sub->id)
                ->whereDate('period_start', '2026-06-01')
                ->count()
        );
    }
}
