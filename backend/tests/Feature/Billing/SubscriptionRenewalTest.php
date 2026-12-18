<?php

namespace Tests\Feature\Billing;

use App\Enums\SubscriptionStatus;
use App\Models\BillingCycle;
use App\Models\Plan;
use App\Models\Restaurant;
use App\Services\SubscriptionBillingService;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SubscriptionRenewalTest extends TestCase
{
    use RefreshDatabase;

    public function test_renewal_moves_past_due_to_grace_period_and_suspends_after_expiry_without_duplicates(): void
    {
        $this->seed(DatabaseSeeder::class);
        $restaurant = Restaurant::query()->where('slug', 'dar-el-yasmine')->firstOrFail();
        $proPlan = Plan::query()->where('code', 'professional')->firstOrFail();
        $basicPlan = Plan::query()->where('code', 'basic')->firstOrFail();

        $billing = app(SubscriptionBillingService::class);
        $subRes = $billing->subscribe($restaurant, $proPlan, 'monthly', 'sandbox_test');
        $billing->markPlatformInvoicePaid($subRes['platform_invoice'], $subRes['payment'], 'tx-initial');

        $sub = $subRes['subscription']->fresh();
        // Move initial billing cycle back 1 month so renewal targets a new calendar period
        $lastMonthStart = CarbonImmutable::now()->subMonth()->subMinute();
        $dueAt = CarbonImmutable::now()->subMinute();
        BillingCycle::withoutGlobalScopes()
            ->where('subscription_id', $sub->id)
            ->update([
                'period_start' => $lastMonthStart->toDateString(),
                'period_end' => $dueAt->toDateString(),
            ]);
        // Schedule downgrade + expire current period cleanly
        $billing->changePlan($sub, $basicPlan, 'monthly');
        $sub->forceFill(['starts_at' => $lastMonthStart, 'ends_at' => $dueAt, 'next_billing_at' => $dueAt])->save();

        // First run creates 1 renewal invoice, applies downgrade, moves to PAST_DUE then GRACE_PERIOD
        $tick1 = $billing->processDueCycles(CarbonImmutable::now());
        $this->assertSame(1, $tick1['renewals_created']);
        $this->assertSame(1, $tick1['downgrades_applied']);

        $afterFirst = $sub->fresh();
        $this->assertSame($basicPlan->id, $afterFirst->plan_id);
        $this->assertSame(SubscriptionStatus::GRACE_PERIOD, $afterFirst->status);
        $this->assertTrue($afterFirst->isCurrentlyValid());

        // Re-running immediately must be idempotent (zero duplicate billing cycles)
        $cyclesBefore = BillingCycle::withoutGlobalScopes()->where('subscription_id', $sub->id)->count();
        $billing->processDueCycles(CarbonImmutable::now());
        $this->assertSame($cyclesBefore, BillingCycle::withoutGlobalScopes()->where('subscription_id', $sub->id)->count());

        // After grace window expires, subscription suspends
        $billing->processDueCycles(CarbonImmutable::now()->addDays(10));
        $this->assertSame(SubscriptionStatus::SUSPENDED, $sub->fresh()->status);
        $this->assertFalse($sub->fresh()->isCurrentlyValid());
    }
}
