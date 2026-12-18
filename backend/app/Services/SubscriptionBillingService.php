<?php

namespace App\Services;

use App\Enums\SubscriptionStatus;
use App\Models\BillingCycle;
use App\Models\Plan;
use App\Models\PlatformInvoice;
use App\Models\PlatformSetting;
use App\Models\Restaurant;
use App\Models\Subscription;
use App\Models\SubscriptionEvent;
use App\Models\SubscriptionItem;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionUsageSnapshot;
use App\Models\User;
use App\Services\Billing\SubscriptionGatewayRegistry;
use App\Support\MoneyMath;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Domain B: Platform Subscription Billing & Recurring Cycle Engine.
 * Strictly isolated from restaurant POS customer invoices and POS payment ledgers.
 */
class SubscriptionBillingService
{
    public function __construct(
        private readonly InvoiceSequenceService $sequences,
        private readonly SubscriptionGatewayRegistry $gateways,
        private readonly PlanQuotaService $quotas,
        private readonly SecurityAuditService $audit,
    ) {}

    /**
     * Compute deterministic billing period end preserving month-end and leap-year semantics.
     */
    public function computePeriodEnd(CarbonImmutable $start, string $billingCycle, ?int $anchorDay = null): CarbonImmutable
    {
        if ($billingCycle === 'yearly') {
            $next = $start->addYearsNoOverflow(1);
        } else {
            $next = $start->addMonthsNoOverflow(1);
        }

        if ($anchorDay !== null && $anchorDay >= 29) {
            $targetDay = min($anchorDay, $next->daysInMonth);

            return $next->setDay($targetDay);
        }

        return $next;
    }

    /**
     * Initiate a subscription for a restaurant to a configurable plan.
     *
     * @param  array<string, mixed>  $options
     * @return array{subscription: Subscription, billing_cycle: ?BillingCycle, platform_invoice: ?PlatformInvoice, payment: ?SubscriptionPayment, checkout: ?array<string, mixed>}
     */
    public function subscribe(
        Restaurant $restaurant,
        Plan $plan,
        string $billingCycle = 'monthly',
        string $provider = 'manual_transfer',
        ?User $actor = null,
        array $options = [],
        ?Request $request = null
    ): array {
        if (! $plan->is_active) {
            throw ValidationException::withMessages(['plan_id' => ['Selected subscription plan is not currently active.']]);
        }

        if (! in_array($billingCycle, ['monthly', 'yearly'], true)) {
            throw ValidationException::withMessages(['billing_cycle' => ['Billing cycle must be monthly or yearly.']]);
        }

        $adapter = $this->gateways->resolve($provider);
        $priceMinor = $billingCycle === 'yearly' ? (int) $plan->price_yearly_minor : (int) $plan->price_monthly_minor;
        $isTrial = $priceMinor === 0 || (! empty($options['start_trial']) && (int) $plan->trial_days > 0);
        $now = CarbonImmutable::now();

        return DB::transaction(function () use ($restaurant, $plan, $billingCycle, $adapter, $priceMinor, $isTrial, $now, $actor, $options, $request): array {
            $startsAt = $now;
            $endsAt = $isTrial
                ? $now->addDays(max(1, (int) ($plan->trial_days ?: 14)))
                : $this->computePeriodEnd($startsAt, $billingCycle, $startsAt->day);

            $status = $isTrial ? SubscriptionStatus::TRIAL : SubscriptionStatus::PENDING;
            $planSnapshot = $this->buildPlanSnapshot($plan, $billingCycle, $priceMinor);

            /** @var Subscription $subscription */
            $subscription = Subscription::withoutGlobalScopes()->create([
                'uuid' => (string) Str::uuid(),
                'restaurant_id' => $restaurant->id,
                'plan_id' => $plan->id,
                'status' => $status,
                'billing_cycle' => $billingCycle,
                'activation_method' => $adapter->providerCode(),
                'price_minor' => $priceMinor,
                'currency_code' => $plan->currency_code ?: 'DZD',
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'trial_ends_at' => $isTrial ? $endsAt : null,
                'auto_renew' => (bool) ($options['auto_renew'] ?? true),
                'next_billing_at' => $endsAt,
                'plan_snapshot' => $planSnapshot,
            ]);

            SubscriptionItem::withoutGlobalScopes()->create([
                'subscription_id' => $subscription->id,
                'restaurant_id' => $restaurant->id,
                'item_type' => 'base_plan',
                'code' => $plan->code,
                'description' => $plan->name ?? ['en' => $plan->code],
                'quantity' => 1,
                'unit_price_minor' => $priceMinor,
                'total_minor' => $priceMinor,
                'currency_code' => $subscription->currency_code,
            ]);

            $this->recordEvent($subscription, 'subscription.created', null, $status->value, $actor, [
                'plan_code' => $plan->code,
                'billing_cycle' => $billingCycle,
                'provider' => $adapter->providerCode(),
                'is_trial' => $isTrial,
            ]);

            $this->captureUsageSnapshot($subscription, null);

            if ($isTrial && $priceMinor === 0) {
                return [
                    'subscription' => $subscription->fresh(['plan', 'items']),
                    'billing_cycle' => null,
                    'platform_invoice' => null,
                    'payment' => null,
                    'checkout' => null,
                ];
            }

            $cycleAndInvoice = $this->createCycleAndPlatformInvoice(
                $subscription,
                $restaurant,
                $plan,
                $startsAt,
                $endsAt,
                $priceMinor,
                (string) ($options['locale'] ?? $restaurant->default_locale ?? 'en')
            );

            $payment = SubscriptionPayment::withoutGlobalScopes()->create([
                'uuid' => (string) Str::uuid(),
                'subscription_id' => $subscription->id,
                'restaurant_id' => $restaurant->id,
                'amount_minor' => (int) $cycleAndInvoice['invoice']->total_minor,
                'currency_code' => $cycleAndInvoice['invoice']->currency_code,
                'payment_method' => $adapter->providerCode() === 'manual_transfer' ? 'manual_bank' : 'online_gateway',
                'status' => $adapter->providerCode() === 'manual_transfer' ? 'submitted' : 'pending',
                'reference_number' => $options['reference_number'] ?? null,
                'gateway_provider' => $adapter->providerCode(),
                'submitted_at' => now(),
                'metadata' => [
                    'platform_invoice_number' => $cycleAndInvoice['invoice']->invoice_number,
                    'billing_cycle_uuid' => $cycleAndInvoice['cycle']->uuid,
                ],
            ]);

            $checkout = null;
            if ($adapter->supportsAutomatedCheckout() || $adapter->providerCode() === 'manual_transfer') {
                $checkout = $adapter->createCheckoutSession($payment, $cycleAndInvoice['invoice'], $options);
                $payment->forceFill([
                    'gateway_transaction_id' => $checkout['gateway_transaction_id'],
                    'metadata' => array_merge($payment->metadata ?? [], $checkout['metadata'] ?? []),
                ])->save();
            }

            if ($actor) {
                $this->audit->recordAudit(
                    'billing.subscribed',
                    'restaurant_user',
                    $actor,
                    $restaurant->id,
                    Subscription::class,
                    $subscription->id,
                    null,
                    [
                        'plan_code' => $plan->code,
                        'billing_cycle' => $billingCycle,
                        'platform_invoice' => $cycleAndInvoice['invoice']->invoice_number,
                        'provider' => $adapter->providerCode(),
                    ],
                    $request
                );
            }

            return [
                'subscription' => $subscription->fresh(['plan', 'items']),
                'billing_cycle' => $cycleAndInvoice['cycle'],
                'platform_invoice' => $cycleAndInvoice['invoice'],
                'payment' => $payment->fresh(),
                'checkout' => $checkout,
            ];
        });
    }

    /**
     * Upgrade (immediate billing) or downgrade (scheduled at end of current period).
     *
     * @return array<string, mixed>
     */
    public function changePlan(
        Subscription $subscription,
        Plan $targetPlan,
        string $billingCycle,
        string $provider = 'sandbox_test',
        ?User $actor = null,
        ?Request $request = null
    ): array {
        if (! $targetPlan->is_active) {
            throw ValidationException::withMessages(['plan_id' => ['Target plan is not active.']]);
        }

        if (! in_array($billingCycle, ['monthly', 'yearly'], true)) {
            throw ValidationException::withMessages(['billing_cycle' => ['Billing cycle must be monthly or yearly.']]);
        }

        return DB::transaction(function () use ($subscription, $targetPlan, $billingCycle, $provider, $actor, $request): array {
            /** @var Subscription $lockedSub */
            $lockedSub = Subscription::withoutGlobalScopes()
                ->with('plan')
                ->lockForUpdate()
                ->findOrFail($subscription->id);

            $currentPrice = (int) $lockedSub->price_minor;
            $newPrice = $billingCycle === 'yearly' ? (int) $targetPlan->price_yearly_minor : (int) $targetPlan->price_monthly_minor;
            $isDowngrade = $newPrice < $currentPrice || ((int) $targetPlan->sort_order < (int) ($lockedSub->plan?->sort_order ?? 0));

            if ($isDowngrade) {
                $effectiveAt = $lockedSub->ends_at ?: now()->addMonth();
                $lockedSub->forceFill([
                    'pending_plan_id' => $targetPlan->id,
                    'pending_billing_cycle' => $billingCycle,
                    'scheduled_change_at' => $effectiveAt,
                ])->save();

                $this->recordEvent($lockedSub, 'subscription.downgrade_scheduled', $lockedSub->status->value, $lockedSub->status->value, $actor, [
                    'from_plan' => $lockedSub->plan?->code,
                    'to_plan' => $targetPlan->code,
                    'billing_cycle' => $billingCycle,
                    'scheduled_change_at' => $effectiveAt->toIso8601String(),
                ]);

                return [
                    'change_type' => 'downgrade_scheduled',
                    'effective_at' => $effectiveAt->toIso8601String(),
                    'subscription' => $lockedSub->fresh(['plan', 'pendingPlan']),
                    'platform_invoice' => null,
                    'payment' => null,
                    'checkout' => null,
                ];
            }

            // Upgrade: issue platform invoice for the target plan period, preserving audit history
            $restaurant = Restaurant::query()->findOrFail($lockedSub->restaurant_id);
            $adapter = $this->gateways->resolve($provider);
            $startsAt = CarbonImmutable::now();
            $endsAt = $this->computePeriodEnd($startsAt, $billingCycle, $startsAt->day);

            $lockedSub->forceFill([
                'pending_plan_id' => $targetPlan->id,
                'pending_billing_cycle' => $billingCycle,
                'scheduled_change_at' => $startsAt,
            ])->save();

            $cycleAndInvoice = $this->createCycleAndPlatformInvoice(
                $lockedSub,
                $restaurant,
                $targetPlan,
                $startsAt,
                $endsAt,
                $newPrice,
                $restaurant->default_locale ?: 'en'
            );

            $payment = SubscriptionPayment::withoutGlobalScopes()->create([
                'uuid' => (string) Str::uuid(),
                'subscription_id' => $lockedSub->id,
                'restaurant_id' => $restaurant->id,
                'amount_minor' => (int) $cycleAndInvoice['invoice']->total_minor,
                'currency_code' => $cycleAndInvoice['invoice']->currency_code,
                'payment_method' => $adapter->providerCode() === 'manual_transfer' ? 'manual_bank' : 'online_gateway',
                'status' => $adapter->providerCode() === 'manual_transfer' ? 'submitted' : 'pending',
                'gateway_provider' => $adapter->providerCode(),
                'submitted_at' => now(),
                'metadata' => [
                    'platform_invoice_number' => $cycleAndInvoice['invoice']->invoice_number,
                    'upgrade_to_plan_id' => $targetPlan->id,
                    'upgrade_billing_cycle' => $billingCycle,
                ],
            ]);

            $checkout = $adapter->supportsAutomatedCheckout() || $adapter->providerCode() === 'manual_transfer'
                ? $adapter->createCheckoutSession($payment, $cycleAndInvoice['invoice'])
                : null;

            if ($checkout) {
                $payment->forceFill([
                    'gateway_transaction_id' => $checkout['gateway_transaction_id'],
                ])->save();
            }

            $this->recordEvent($lockedSub, 'subscription.upgrade_initiated', $lockedSub->status->value, $lockedSub->status->value, $actor, [
                'from_plan' => $lockedSub->plan?->code,
                'to_plan' => $targetPlan->code,
                'platform_invoice' => $cycleAndInvoice['invoice']->invoice_number,
            ]);

            if ($actor) {
                $this->audit->recordAudit(
                    'billing.upgrade_initiated',
                    'restaurant_user',
                    $actor,
                    $restaurant->id,
                    Subscription::class,
                    $lockedSub->id,
                    null,
                    ['target_plan' => $targetPlan->code, 'invoice' => $cycleAndInvoice['invoice']->invoice_number],
                    $request
                );
            }

            return [
                'change_type' => 'upgrade_pending_payment',
                'effective_at' => $startsAt->toIso8601String(),
                'subscription' => $lockedSub->fresh(['plan', 'pendingPlan']),
                'platform_invoice' => $cycleAndInvoice['invoice'],
                'payment' => $payment->fresh(),
                'checkout' => $checkout,
            ];
        });
    }

    public function cancel(Subscription $subscription, bool $immediate = false, ?string $reason = null, ?User $actor = null, ?Request $request = null): Subscription
    {
        return DB::transaction(function () use ($subscription, $immediate, $reason, $actor, $request): Subscription {
            /** @var Subscription $locked */
            $locked = Subscription::withoutGlobalScopes()->lockForUpdate()->findOrFail($subscription->id);
            $oldStatus = $locked->status?->value ?? '';

            $updates = [
                'auto_renew' => false,
                'cancelled_at' => now(),
                'notes' => $reason ?: $locked->notes,
            ];

            if ($immediate && $locked->status?->canTransitionTo(SubscriptionStatus::CANCELLED)) {
                $updates['status'] = SubscriptionStatus::CANCELLED;
                $updates['ends_at'] = now();
                $updates['next_billing_at'] = null;
            }

            $locked->forceFill($updates)->save();

            $this->recordEvent($locked, $immediate ? 'subscription.cancelled' : 'subscription.auto_renew_disabled', $oldStatus, $locked->status->value, $actor, [
                'reason' => $reason,
                'immediate' => $immediate,
            ]);

            if ($actor) {
                $this->audit->recordAudit(
                    'billing.cancelled',
                    'restaurant_user',
                    $actor,
                    $locked->restaurant_id,
                    Subscription::class,
                    $locked->id,
                    ['status' => $oldStatus],
                    ['status' => $locked->status->value, 'auto_renew' => false, 'immediate' => $immediate],
                    $request
                );
            }

            return $locked->fresh(['plan', 'pendingPlan']);
        });
    }

    /**
     * Authoritatively settle a platform invoice after verified webhook confirmation or platform admin approval.
     */
    public function markPlatformInvoicePaid(
        PlatformInvoice $invoice,
        ?SubscriptionPayment $payment = null,
        ?string $externalRef = null,
        ?User $actor = null
    ): PlatformInvoice {
        return DB::transaction(function () use ($invoice, $payment, $externalRef, $actor): PlatformInvoice {
            /** @var PlatformInvoice $lockedInvoice */
            $lockedInvoice = PlatformInvoice::withoutGlobalScopes()->lockForUpdate()->findOrFail($invoice->id);

            if ($lockedInvoice->status === 'paid') {
                return $lockedInvoice->fresh(['subscription.plan', 'billingCycle']);
            }

            $now = CarbonImmutable::now();

            $lockedInvoice->forceFill([
                'status' => 'paid',
                'paid_minor' => $lockedInvoice->total_minor,
                'remaining_minor' => 0,
                'paid_at' => $now,
            ])->save();

            if ($lockedInvoice->billing_cycle_id) {
                BillingCycle::withoutGlobalScopes()
                    ->where('id', $lockedInvoice->billing_cycle_id)
                    ->update(['status' => 'paid', 'next_retry_at' => null, 'updated_at' => $now]);
            }

            if ($payment) {
                $payment->forceFill([
                    'status' => 'verified',
                    'gateway_transaction_id' => $externalRef ?: $payment->gateway_transaction_id,
                    'verified_by' => $actor?->id,
                    'verified_at' => $now,
                ])->save();
            }

            /** @var Subscription $subscription */
            $subscription = Subscription::withoutGlobalScopes()->lockForUpdate()->findOrFail($lockedInvoice->subscription_id);
            $oldStatus = $subscription->status?->value;

            $meta = $payment?->metadata ?? [];
            if (! empty($meta['upgrade_to_plan_id'])) {
                $newPlan = Plan::query()->find((int) $meta['upgrade_to_plan_id']);
                $newCycle = (string) ($meta['upgrade_billing_cycle'] ?? $subscription->billing_cycle);
                if ($newPlan) {
                    $newPrice = $newCycle === 'yearly' ? (int) $newPlan->price_yearly_minor : (int) $newPlan->price_monthly_minor;
                    $subscription->plan_id = $newPlan->id;
                    $subscription->billing_cycle = $newCycle;
                    $subscription->price_minor = $newPrice;
                    $subscription->plan_snapshot = $this->buildPlanSnapshot($newPlan, $newCycle, $newPrice);
                    $subscription->pending_plan_id = null;
                    $subscription->pending_billing_cycle = null;
                    $subscription->scheduled_change_at = null;
                }
            }

            $cycle = $lockedInvoice->billing_cycle_id
                ? BillingCycle::withoutGlobalScopes()->find($lockedInvoice->billing_cycle_id)
                : null;

            $periodEnd = $cycle?->period_end
                ? CarbonImmutable::parse($cycle->period_end)->endOfDay()
                : $this->computePeriodEnd($now, $subscription->billing_cycle, $now->day);

            $subscription->forceFill([
                'status' => SubscriptionStatus::ACTIVE,
                'starts_at' => $subscription->starts_at ?: $now,
                'ends_at' => $periodEnd,
                'next_billing_at' => $periodEnd,
                'past_due_at' => null,
                'grace_ends_at' => null,
                'billing_retry_count' => 0,
                'last_retry_at' => null,
                'approved_at' => $subscription->approved_at ?: $now,
            ])->save();

            $this->recordEvent($subscription, 'payment.settled', $oldStatus, SubscriptionStatus::ACTIVE->value, $actor, [
                'platform_invoice_number' => $lockedInvoice->invoice_number,
                'amount_minor' => (int) $lockedInvoice->total_minor,
                'currency_code' => $lockedInvoice->currency_code,
                'external_ref' => $externalRef,
            ]);

            $this->captureUsageSnapshot($subscription, $cycle);

            return $lockedInvoice->fresh(['subscription.plan', 'billingCycle']);
        });
    }

    /**
     * Scheduler-safe recurring cycle processor (idempotent per period_start/period_end).
     *
     * @return array{renewals_created: int, past_due_marked: int, grace_entered: int, suspended: int, downgrades_applied: int}
     */
    public function processDueCycles(?CarbonImmutable $asOf = null): array
    {
        $now = $asOf ?: CarbonImmutable::now();
        $graceDays = $this->resolveGraceDays();
        $summary = [
            'renewals_created' => 0,
            'past_due_marked' => 0,
            'grace_entered' => 0,
            'suspended' => 0,
            'downgrades_applied' => 0,
        ];

        // 1. Apply due renewals for auto-renewing active/trial subscriptions
        $dueSubscriptions = Subscription::withoutGlobalScopes()
            ->with(['plan', 'pendingPlan'])
            ->whereIn('status', [SubscriptionStatus::ACTIVE->value, SubscriptionStatus::TRIAL->value])
            ->where('auto_renew', true)
            ->whereNotNull('ends_at')
            ->where('ends_at', '<=', $now)
            ->get();

        foreach ($dueSubscriptions as $sub) {
            DB::transaction(function () use ($sub, $now, $graceDays, &$summary): void {
                /** @var Subscription $locked */
                $locked = Subscription::withoutGlobalScopes()->with(['plan', 'pendingPlan'])->lockForUpdate()->findOrFail($sub->id);

                if ($locked->pending_plan_id && $locked->pendingPlan) {
                    $targetPlan = $locked->pendingPlan;
                    $targetCycle = $locked->pending_billing_cycle ?: $locked->billing_cycle;
                    $targetPrice = $targetCycle === 'yearly' ? (int) $targetPlan->price_yearly_minor : (int) $targetPlan->price_monthly_minor;
                    $locked->forceFill([
                        'plan_id' => $targetPlan->id,
                        'billing_cycle' => $targetCycle,
                        'price_minor' => $targetPrice,
                        'plan_snapshot' => $this->buildPlanSnapshot($targetPlan, $targetCycle, $targetPrice),
                        'pending_plan_id' => null,
                        'pending_billing_cycle' => null,
                        'scheduled_change_at' => null,
                    ])->save();
                    $summary['downgrades_applied']++;
                }

                $periodStart = CarbonImmutable::parse($locked->ends_at);
                $anchorDay = $locked->starts_at ? CarbonImmutable::parse($locked->starts_at)->day : $periodStart->day;
                $periodEnd = $this->computePeriodEnd($periodStart, $locked->billing_cycle, $anchorDay);

                $existingCycle = BillingCycle::withoutGlobalScopes()
                    ->where('subscription_id', $locked->id)
                    ->whereDate('period_start', $periodStart->toDateString())
                    ->whereDate('period_end', $periodEnd->toDateString())
                    ->exists();

                if ($existingCycle) {
                    return;
                }

                $restaurant = Restaurant::query()->find($locked->restaurant_id);
                $plan = $locked->plan ?: Plan::query()->find($locked->plan_id);
                if (! $restaurant || ! $plan) {
                    return;
                }

                $priceMinor = $locked->billing_cycle === 'yearly' ? (int) $plan->price_yearly_minor : (int) $plan->price_monthly_minor;
                $this->createCycleAndPlatformInvoice(
                    $locked,
                    $restaurant,
                    $plan,
                    $periodStart,
                    $periodEnd,
                    $priceMinor,
                    $restaurant->default_locale ?: 'en'
                );
                $summary['renewals_created']++;

                // Mark past_due & open grace window awaiting verified payment
                $oldStatus = $locked->status->value;
                $locked->forceFill([
                    'status' => SubscriptionStatus::PAST_DUE,
                    'past_due_at' => $now,
                    'grace_ends_at' => $now->addDays($graceDays),
                    'billing_retry_count' => $locked->billing_retry_count + 1,
                    'last_retry_at' => $now,
                ])->save();
                $summary['past_due_marked']++;

                $this->recordEvent($locked, 'subscription.renewal_past_due', $oldStatus, SubscriptionStatus::PAST_DUE->value, null, [
                    'period_start' => $periodStart->toDateString(),
                    'period_end' => $periodEnd->toDateString(),
                    'grace_ends_at' => $now->addDays($graceDays)->toIso8601String(),
                ]);
            });
        }

        // 2. Move past_due subscriptions with active grace window into explicit GRACE_PERIOD after retry tick
        $pastDueSubs = Subscription::withoutGlobalScopes()
            ->where('status', SubscriptionStatus::PAST_DUE->value)
            ->whereNotNull('grace_ends_at')
            ->get();

        foreach ($pastDueSubs as $sub) {
            $graceEnds = CarbonImmutable::parse($sub->grace_ends_at);
            if ($graceEnds->isFuture() && $sub->billing_retry_count >= 1) {
                $sub->forceFill(['status' => SubscriptionStatus::GRACE_PERIOD])->save();
                $this->recordEvent($sub, 'subscription.grace_period_entered', SubscriptionStatus::PAST_DUE->value, SubscriptionStatus::GRACE_PERIOD->value);
                $summary['grace_entered']++;
            } elseif ($graceEnds->lte($now)) {
                $sub->forceFill(['status' => SubscriptionStatus::SUSPENDED])->save();
                $this->recordEvent($sub, 'subscription.suspended_non_payment', SubscriptionStatus::PAST_DUE->value, SubscriptionStatus::SUSPENDED->value);
                $summary['suspended']++;
            }
        }

        // 3. Suspend expired grace periods
        $expiredGraceSubs = Subscription::withoutGlobalScopes()
            ->where('status', SubscriptionStatus::GRACE_PERIOD->value)
            ->whereNotNull('grace_ends_at')
            ->where('grace_ends_at', '<=', $now)
            ->get();

        foreach ($expiredGraceSubs as $sub) {
            $sub->forceFill(['status' => SubscriptionStatus::SUSPENDED])->save();
            $this->recordEvent($sub, 'subscription.suspended_grace_expired', SubscriptionStatus::GRACE_PERIOD->value, SubscriptionStatus::SUSPENDED->value);
            $summary['suspended']++;
        }

        return $summary;
    }

    /**
     * @return array{cycle: BillingCycle, invoice: PlatformInvoice}
     */
    public function createCycleAndPlatformInvoice(
        Subscription $subscription,
        Restaurant $restaurant,
        Plan $plan,
        CarbonImmutable $periodStart,
        CarbonImmutable $periodEnd,
        int $subtotalMinor,
        string $locale = 'en'
    ): array {
        $taxRateBps = $this->resolvePlatformTaxRateBps();
        $taxMinor = MoneyMath::bpsOf($subtotalMinor, $taxRateBps);
        $totalMinor = $subtotalMinor + $taxMinor;
        $currency = $plan->currency_code ?: $subscription->currency_code ?: 'DZD';

        $idempotencyKey = hash('sha256', implode('|', [
            'cycle',
            $subscription->id,
            $periodStart->toDateString(),
            $periodEnd->toDateString(),
        ]));

        $cycle = BillingCycle::withoutGlobalScopes()
            ->where('subscription_id', $subscription->id)
            ->whereDate('period_start', $periodStart->toDateString())
            ->whereDate('period_end', $periodEnd->toDateString())
            ->first();

        if (! $cycle) {
            try {
                $cycle = BillingCycle::withoutGlobalScopes()->create([
                    'uuid' => (string) Str::uuid(),
                    'subscription_id' => $subscription->id,
                    'restaurant_id' => $restaurant->id,
                    'plan_id' => $plan->id,
                    'billing_cycle' => $subscription->billing_cycle,
                    'period_start' => $periodStart->toDateString(),
                    'period_end' => $periodEnd->toDateString(),
                    'status' => 'invoiced',
                    'amount_minor' => $subtotalMinor,
                    'tax_minor' => $taxMinor,
                    'total_minor' => $totalMinor,
                    'currency_code' => $currency,
                    'attempt_count' => 1,
                    'idempotency_key' => $idempotencyKey,
                ]);
            } catch (QueryException) {
                $cycle = BillingCycle::withoutGlobalScopes()
                    ->where('idempotency_key', $idempotencyKey)
                    ->firstOrFail();
            }
        }

        $existingInvoice = PlatformInvoice::withoutGlobalScopes()
            ->where('billing_cycle_id', $cycle->id)
            ->first();

        if ($existingInvoice) {
            return ['cycle' => $cycle, 'invoice' => $existingInvoice];
        }

        $billingSetting = PlatformSetting::query()->where('key', 'platform.billing')->first();
        $issuerLegal = $billingSetting?->value['issuer_legal'] ?? [
            'legal_name' => 'RestoFlow Platform SaaS',
            'address' => 'Hydra Business Center, Algiers, Algeria',
            'commercial_register' => 'RC-PENDING-PLATFORM',
            'tax_id' => 'NIF-PENDING-PLATFORM',
        ];

        $invoiceNumber = $this->sequences->allocatePlatformInvoiceNumber((int) now()->format('Y'));

        $invoice = PlatformInvoice::withoutGlobalScopes()->create([
            'uuid' => (string) Str::uuid(),
            'subscription_id' => $subscription->id,
            'billing_cycle_id' => $cycle->id,
            'restaurant_id' => $restaurant->id,
            'invoice_number' => $invoiceNumber,
            'status' => 'issued',
            'currency_code' => $currency,
            'currency_minor_unit' => 2,
            'locale' => in_array($locale, ['en', 'fr', 'ar'], true) ? $locale : 'en',
            'subtotal_minor' => $subtotalMinor,
            'discount_minor' => 0,
            'tax_rate_bps' => $taxRateBps,
            'tax_minor' => $taxMinor,
            'total_minor' => $totalMinor,
            'paid_minor' => 0,
            'remaining_minor' => $totalMinor,
            'issued_at' => now(),
            'due_at' => now()->addDays($this->resolveGraceDays()),
            'issuer_snapshot' => $issuerLegal,
            'subscriber_snapshot' => [
                'name' => $restaurant->name,
                'legal_name' => $restaurant->legal_name ?: $restaurant->name,
                'email' => $restaurant->email,
                'phone' => $restaurant->phone,
                'address_line' => $restaurant->address_line,
                'commercial_register_number' => $restaurant->commercial_register_number,
                'tax_id_number' => $restaurant->tax_id_number,
            ],
            'plan_snapshot' => $this->buildPlanSnapshot($plan, $subscription->billing_cycle, $subtotalMinor),
        ]);

        return ['cycle' => $cycle, 'invoice' => $invoice];
    }

    public function recordEvent(
        Subscription $subscription,
        string $eventType,
        ?string $fromStatus,
        ?string $toStatus,
        ?User $actor = null,
        array $payload = []
    ): SubscriptionEvent {
        return SubscriptionEvent::withoutGlobalScopes()->create([
            'subscription_id' => $subscription->id,
            'restaurant_id' => $subscription->restaurant_id,
            'actor_id' => $actor?->id,
            'event_type' => $eventType,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'payload' => $payload,
            'occurred_at' => now(),
        ]);
    }

    public function captureUsageSnapshot(Subscription $subscription, ?BillingCycle $cycle = null): SubscriptionUsageSnapshot
    {
        $restaurant = Restaurant::query()->findOrFail($subscription->restaurant_id);
        $usage = $this->quotas->currentUsage($restaurant);

        return SubscriptionUsageSnapshot::withoutGlobalScopes()->create([
            'subscription_id' => $subscription->id,
            'restaurant_id' => $restaurant->id,
            'billing_cycle_id' => $cycle?->id,
            'menus_used' => (int) ($usage['menus'] ?? 0),
            'products_used' => (int) ($usage['products'] ?? 0),
            'staff_used' => (int) ($usage['staff'] ?? 0),
            'tables_used' => (int) ($usage['tables'] ?? 0),
            'orders_count' => $restaurant->orders()->count(),
            'captured_at' => now(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildPlanSnapshot(Plan $plan, string $billingCycle, int $priceMinor): array
    {
        return [
            'id' => $plan->id,
            'code' => $plan->code,
            'name' => $plan->name,
            'billing_cycle' => $billingCycle,
            'price_minor' => $priceMinor,
            'currency_code' => $plan->currency_code ?: 'DZD',
            'max_menus' => $plan->max_menus,
            'max_products' => $plan->max_products,
            'max_staff' => $plan->max_staff,
            'max_tables' => $plan->max_tables,
            'features' => $plan->features ?? [],
        ];
    }

    private function resolveGraceDays(): int
    {
        $setting = PlatformSetting::query()->where('key', 'platform.billing')->first();

        return max(1, (int) ($setting?->value['grace_period_days'] ?? config('services.billing.grace_period_days', 7)));
    }

    private function resolvePlatformTaxRateBps(): int
    {
        $setting = PlatformSetting::query()->where('key', 'platform.billing')->first();

        return max(0, (int) ($setting?->value['default_tax_rate_bps'] ?? config('services.billing.platform_tax_rate_bps', 1900)));
    }
}
