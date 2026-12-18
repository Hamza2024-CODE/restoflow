<?php

namespace Tests\Feature\Billing;

use App\Enums\SubscriptionStatus;
use App\Models\Plan;
use App\Models\Restaurant;
use App\Services\SubscriptionBillingService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SubscriptionLifecycleTest extends TestCase
{
    use CreatesBillingTestFixtures, RefreshDatabase;

    public function test_supports_trial_active_downgrade_schedule_and_cancel_auto_renew(): void
    {
        $this->seed(DatabaseSeeder::class);
        $restaurant = Restaurant::query()->where('slug', 'dar-el-yasmine')->firstOrFail();
        $owner = $restaurant->memberships()->with('user')->firstOrFail()->user;

        $billing = app(SubscriptionBillingService::class);
        $trialPlan = Plan::query()->where('code', 'free_trial')->firstOrFail();
        $proPlan = Plan::query()->where('code', 'professional')->firstOrFail();
        $basicPlan = Plan::query()->where('code', 'basic')->firstOrFail();

        // Free trial starts immediately in TRIAL status
        $trialRes = $billing->subscribe($restaurant, $trialPlan, 'monthly', 'manual_transfer', $owner);
        $this->assertSame(SubscriptionStatus::TRIAL, $trialRes['subscription']->status);
        $this->assertTrue($trialRes['subscription']->isCurrentlyValid());

        // Paid plan creates pending subscription + platform invoice
        $paidRes = $billing->subscribe($restaurant, $proPlan, 'monthly', 'sandbox_test', $owner);
        $sub = $paidRes['subscription'];
        $this->assertSame(SubscriptionStatus::PENDING, $sub->status);
        $this->assertStringStartsWith('PLAT-', $paidRes['platform_invoice']->invoice_number);

        // Settling invoice moves subscription to ACTIVE
        $billing->markPlatformInvoicePaid($paidRes['platform_invoice'], $paidRes['payment'], 'sbx_tx_1', $owner);
        $this->assertSame(SubscriptionStatus::ACTIVE, $sub->fresh()->status);

        // Downgrading schedules pending change at period end without stripping current active plan
        $downRes = $billing->changePlan($sub->fresh(), $basicPlan, 'monthly', 'sandbox_test', $owner);
        $this->assertSame('downgrade_scheduled', $downRes['change_type']);
        $this->assertSame($proPlan->id, $sub->fresh()->plan_id);
        $this->assertSame($basicPlan->id, $sub->fresh()->pending_plan_id);

        // Cancelling disables auto_renew
        $cancelled = $billing->cancel($sub->fresh(), false, 'Moving to annual contract later', $owner);
        $this->assertFalse($cancelled->auto_renew);
        $this->assertNotNull($cancelled->cancelled_at);
    }
}
