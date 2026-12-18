<?php

namespace Tests\Feature\Billing;

use App\Services\SubscriptionBillingService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SubscriptionBillingCycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_handles_month_end_and_leap_year_dates_accurately(): void
    {
        $billing = app(SubscriptionBillingService::class);

        // Non-leap year: Jan 31 -> Feb 28 -> Mar 31
        $jan31 = CarbonImmutable::parse('2025-01-31');
        $febEnd = $billing->computePeriodEnd($jan31, 'monthly', 31);
        $marEnd = $billing->computePeriodEnd($febEnd, 'monthly', 31);
        $this->assertSame('2025-02-28', $febEnd->toDateString());
        $this->assertSame('2025-03-31', $marEnd->toDateString());

        // Leap year: Jan 31 2024 -> Feb 29 2024 -> Mar 31 2024
        $leapJan = CarbonImmutable::parse('2024-01-31');
        $leapFeb = $billing->computePeriodEnd($leapJan, 'monthly', 31);
        $this->assertSame('2024-02-29', $leapFeb->toDateString());

        // Yearly cycle starting leap day: 2024-02-29 -> 2025-02-28 (no overflow to Mar 1)
        $yearly = $billing->computePeriodEnd(CarbonImmutable::parse('2024-02-29'), 'yearly', 29);
        $this->assertSame('2025-02-28', $yearly->toDateString());
    }
}
