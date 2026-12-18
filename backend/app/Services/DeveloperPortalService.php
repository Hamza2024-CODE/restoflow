<?php

namespace App\Services;

use App\Enums\RestaurantStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\ContactInquiry;
use App\Models\Plan;
use App\Models\PlatformSetting;
use App\Models\Restaurant;
use App\Models\SecurityEvent;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use App\Models\User;
use App\Support\CurrencyFormatter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DeveloperPortalService
{
    public function __construct(
        private readonly SecurityAuditService $audit,
    ) {}

    public function dashboardSummary(): array
    {
        $totalRestaurants = Restaurant::query()->count();
        $pendingApprovals = Restaurant::query()->where('status', RestaurantStatus::PENDING_APPROVAL->value)->count();
        $activeRestaurants = Restaurant::query()->where('status', RestaurantStatus::ACTIVE->value)->count();
        $suspendedRestaurants = Restaurant::query()->where('status', RestaurantStatus::SUSPENDED->value)->count();

        $activeSubscriptions = Subscription::query()
            ->whereIn('status', [SubscriptionStatus::ACTIVE->value, SubscriptionStatus::APPROVED->value])
            ->count();

        $pendingPayments = SubscriptionPayment::query()
            ->whereIn('status', ['pending', 'submitted'])
            ->count();

        $openTickets = SupportTicket::query()
            ->whereIn('status', ['open', 'in_progress', 'waiting_restaurant'])
            ->count();

        $newInquiries = ContactInquiry::query()
            ->where('status', 'new')
            ->count();

        $securityAlerts24h = SecurityEvent::query()
            ->whereIn('severity', ['high', 'critical'])
            ->where('created_at', '>=', now()->subDay())
            ->count();

        $monthlyRevenueMinor = (int) Subscription::query()
            ->where('status', SubscriptionStatus::ACTIVE->value)
            ->where('billing_cycle', 'monthly')
            ->sum('price_minor');

        $yearlyNormalizedMinor = (int) round(
            Subscription::query()
                ->where('status', SubscriptionStatus::ACTIVE->value)
                ->where('billing_cycle', 'yearly')
                ->sum('price_minor') / 12
        );

        $estimatedMrrMinor = $monthlyRevenueMinor + $yearlyNormalizedMinor;

        return [
            'kpis' => [
                'total_restaurants' => $totalRestaurants,
                'pending_approvals' => $pendingApprovals,
                'active_restaurants' => $activeRestaurants,
                'suspended_restaurants' => $suspendedRestaurants,
                'active_subscriptions' => $activeSubscriptions,
                'pending_payments' => $pendingPayments,
                'open_support_tickets' => $openTickets,
                'new_contact_inquiries' => $newInquiries,
                'security_alerts_24h' => $securityAlerts24h,
                'estimated_mrr_minor' => $estimatedMrrMinor,
                'estimated_mrr_formatted' => CurrencyFormatter::formatMinor($estimatedMrrMinor, 'DZD', 2, app()->getLocale()),
            ],
            'recent_restaurants' => Restaurant::query()
                ->with(['activeSubscription.plan'])
                ->latest('id')
                ->limit(5)
                ->get(),
            'recent_audit_logs' => AuditLog::query()
                ->with('actor:id,name,email')
                ->latest('id')
                ->limit(8)
                ->get(),
            'recent_security_events' => SecurityEvent::query()
                ->with('user:id,name,email')
                ->latest('id')
                ->limit(6)
                ->get(),
        ];
    }

    public function approveRestaurant(Restaurant $restaurant, User $developer, Request $request): Restaurant
    {
        return DB::transaction(function () use ($restaurant, $developer, $request) {
            $oldStatus = $restaurant->status?->value;

            $restaurant->forceFill([
                'status' => RestaurantStatus::ACTIVE,
                'approved_at' => now(),
                'approved_by' => $developer->id,
                'rejection_reason' => null,
                'suspended_at' => null,
                'suspension_reason' => null,
            ])->save();

            // Activate pending free-trial subscription automatically on approval
            $pendingTrial = $restaurant->subscriptions()
                ->with('plan')
                ->where('status', SubscriptionStatus::PENDING->value)
                ->where('billing_cycle', 'trial')
                ->latest('id')
                ->first();

            if ($pendingTrial) {
                $trialDays = $pendingTrial->plan?->trial_days ?: 14;
                $pendingTrial->forceFill([
                    'status' => SubscriptionStatus::ACTIVE,
                    'starts_at' => now(),
                    'trial_ends_at' => now()->addDays($trialDays),
                    'ends_at' => now()->addDays($trialDays),
                    'approved_by' => $developer->id,
                    'approved_at' => now(),
                ])->save();
            }

            $this->audit->recordAudit(
                'restaurant.approved',
                'developer',
                $developer,
                $restaurant->id,
                Restaurant::class,
                $restaurant->id,
                ['status' => $oldStatus],
                ['status' => RestaurantStatus::ACTIVE->value],
                $request
            );

            return $restaurant->fresh(['activeSubscription.plan', 'settings']);
        });
    }

    public function rejectRestaurant(Restaurant $restaurant, User $developer, string $reason, Request $request): Restaurant
    {
        return DB::transaction(function () use ($restaurant, $developer, $reason, $request) {
            $oldStatus = $restaurant->status?->value;

            $restaurant->forceFill([
                'status' => RestaurantStatus::REJECTED,
                'rejection_reason' => $reason,
            ])->save();

            $restaurant->subscriptions()
                ->where('status', SubscriptionStatus::PENDING->value)
                ->update([
                    'status' => SubscriptionStatus::CANCELLED->value,
                    'cancelled_at' => now(),
                ]);

            $this->audit->recordAudit(
                'restaurant.rejected',
                'developer',
                $developer,
                $restaurant->id,
                Restaurant::class,
                $restaurant->id,
                ['status' => $oldStatus],
                ['status' => RestaurantStatus::REJECTED->value, 'reason' => $reason],
                $request
            );

            return $restaurant->fresh();
        });
    }

    public function suspendRestaurant(Restaurant $restaurant, User $developer, string $reason, Request $request): Restaurant
    {
        $oldStatus = $restaurant->status?->value;

        $restaurant->forceFill([
            'status' => RestaurantStatus::SUSPENDED,
            'suspended_at' => now(),
            'suspension_reason' => $reason,
        ])->save();

        $this->audit->recordAudit(
            'restaurant.suspended',
            'developer',
            $developer,
            $restaurant->id,
            Restaurant::class,
            $restaurant->id,
            ['status' => $oldStatus],
            ['status' => RestaurantStatus::SUSPENDED->value, 'reason' => $reason],
            $request
        );

        return $restaurant->fresh();
    }

    public function reactivateRestaurant(Restaurant $restaurant, User $developer, Request $request): Restaurant
    {
        $oldStatus = $restaurant->status?->value;

        $restaurant->forceFill([
            'status' => RestaurantStatus::ACTIVE,
            'suspended_at' => null,
            'suspension_reason' => null,
            'approved_at' => $restaurant->approved_at ?? now(),
            'approved_by' => $restaurant->approved_by ?? $developer->id,
        ])->save();

        $this->audit->recordAudit(
            'restaurant.reactivated',
            'developer',
            $developer,
            $restaurant->id,
            Restaurant::class,
            $restaurant->id,
            ['status' => $oldStatus],
            ['status' => RestaurantStatus::ACTIVE->value],
            $request
        );

        return $restaurant->fresh();
    }

    public function createSubscription(Restaurant $restaurant, Plan $plan, string $billingCycle, User $developer, ?string $notes, Request $request): Subscription
    {
        return DB::transaction(function () use ($restaurant, $plan, $billingCycle, $developer, $notes, $request) {
            // Cancel/expire prior active subscriptions cleanly
            $restaurant->subscriptions()
                ->whereIn('status', [SubscriptionStatus::ACTIVE->value, SubscriptionStatus::APPROVED->value])
                ->update(['status' => SubscriptionStatus::EXPIRED->value]);

            $now = now();
            $endsAt = match ($billingCycle) {
                'trial' => $now->copy()->addDays($plan->trial_days ?: 14),
                'yearly' => $now->copy()->addYear(),
                default => $now->copy()->addMonth(),
            };

            $priceMinor = match ($billingCycle) {
                'trial' => 0,
                'yearly' => $plan->price_yearly_minor,
                default => $plan->price_monthly_minor,
            };

            $subscription = Subscription::create([
                'uuid' => (string) Str::uuid(),
                'restaurant_id' => $restaurant->id,
                'plan_id' => $plan->id,
                'status' => SubscriptionStatus::ACTIVE,
                'billing_cycle' => $billingCycle,
                'activation_method' => 'manual_developer',
                'price_minor' => $priceMinor,
                'currency_code' => $plan->currency_code,
                'starts_at' => $now,
                'ends_at' => $endsAt,
                'trial_ends_at' => $billingCycle === 'trial' ? $endsAt : null,
                'approved_by' => $developer->id,
                'approved_at' => $now,
                'notes' => $notes,
                'plan_snapshot' => [
                    'code' => $plan->code,
                    'max_menus' => $plan->max_menus,
                    'max_products' => $plan->max_products,
                    'max_staff' => $plan->max_staff,
                    'max_tables' => $plan->max_tables,
                ],
            ]);

            $this->audit->recordAudit(
                'subscription.assigned',
                'developer',
                $developer,
                $restaurant->id,
                Subscription::class,
                $subscription->id,
                null,
                ['plan_code' => $plan->code, 'billing_cycle' => $billingCycle],
                $request
            );

            return $subscription->load(['restaurant', 'plan']);
        });
    }

    public function verifySubscriptionPayment(SubscriptionPayment $payment, User $developer, ?string $notes, Request $request): SubscriptionPayment
    {
        return DB::transaction(function () use ($payment, $developer, $notes, $request) {
            if ($payment->status === 'verified') {
                throw new \InvalidArgumentException('Payment has already been verified.');
            }

            $now = now();
            $oldStatus = $payment->status;

            $payment->forceFill([
                'status' => 'verified',
                'verified_by' => $developer->id,
                'verified_at' => $now,
                'rejection_reason' => null,
                'metadata' => array_merge($payment->metadata ?? [], array_filter(['verification_notes' => $notes])),
            ])->save();

            $subscription = $payment->subscription()->with(['plan', 'restaurant'])->firstOrFail();

            // Supersede any older active subscriptions for the same tenant
            Subscription::query()
                ->where('restaurant_id', $subscription->restaurant_id)
                ->where('id', '!=', $subscription->id)
                ->whereIn('status', [SubscriptionStatus::ACTIVE->value, SubscriptionStatus::APPROVED->value])
                ->update(['status' => SubscriptionStatus::EXPIRED->value]);

            $startsAt = $now;
            $endsAt = $subscription->billing_cycle === 'yearly'
                ? $now->copy()->addYear()
                : $now->copy()->addMonth();

            $subscription->forceFill([
                'status' => SubscriptionStatus::ACTIVE,
                'activation_method' => $payment->payment_method === 'online_gateway' ? 'online_gateway' : 'manual_developer',
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'approved_by' => $developer->id,
                'approved_at' => $now,
            ])->save();

            $restaurant = $subscription->restaurant;
            if ($restaurant && in_array($restaurant->status, [RestaurantStatus::PENDING_APPROVAL, RestaurantStatus::APPROVED], true)) {
                $restaurant->forceFill([
                    'status' => RestaurantStatus::ACTIVE,
                    'approved_at' => $restaurant->approved_at ?? $now,
                    'approved_by' => $restaurant->approved_by ?? $developer->id,
                ])->save();
            }

            $this->audit->recordAudit(
                'subscription_payment.verified',
                'developer',
                $developer,
                $payment->restaurant_id,
                SubscriptionPayment::class,
                $payment->id,
                ['status' => $oldStatus],
                ['status' => 'verified', 'subscription_id' => $subscription->id],
                $request
            );

            return $payment->fresh(['subscription.plan', 'restaurant']);
        });
    }

    public function rejectSubscriptionPayment(SubscriptionPayment $payment, User $developer, string $reason, Request $request): SubscriptionPayment
    {
        $oldStatus = $payment->status;

        $payment->forceFill([
            'status' => 'rejected',
            'verified_by' => $developer->id,
            'verified_at' => now(),
            'rejection_reason' => $reason,
        ])->save();

        $this->audit->recordAudit(
            'subscription_payment.rejected',
            'developer',
            $developer,
            $payment->restaurant_id,
            SubscriptionPayment::class,
            $payment->id,
            ['status' => $oldStatus],
            ['status' => 'rejected', 'reason' => $reason],
            $request
        );

        return $payment->fresh(['subscription.plan', 'restaurant']);
    }

    public function updateUserStatus(User $target, UserStatus $newStatus, User $developer, Request $request): User
    {
        if ($target->id === $developer->id && $newStatus !== UserStatus::ACTIVE) {
            throw new \InvalidArgumentException('Cannot suspend or lock your own developer account.');
        }

        $oldStatus = $target->status?->value;
        $updates = ['status' => $newStatus];
        if ($newStatus === UserStatus::ACTIVE) {
            $updates['failed_login_count'] = 0;
            $updates['locked_until'] = null;
        }

        $target->forceFill($updates)->save();

        if ($newStatus !== UserStatus::ACTIVE) {
            $target->tokens()->delete();
        }

        $this->audit->recordAudit(
            'user.status_updated',
            'developer',
            $developer,
            null,
            User::class,
            $target->id,
            ['status' => $oldStatus],
            ['status' => $newStatus->value],
            $request
        );

        return $target->fresh();
    }

    public function replyToTicket(SupportTicket $ticket, User $developer, string $body, bool $internalNote, Request $request): SupportTicketMessage
    {
        return DB::transaction(function () use ($ticket, $developer, $body, $internalNote, $request) {
            $message = SupportTicketMessage::create([
                'ticket_id' => $ticket->id,
                'sender_id' => $developer->id,
                'body' => $body,
                'is_internal_note' => $internalNote,
            ]);

            $ticket->forceFill([
                'last_reply_at' => now(),
                'assigned_to' => $ticket->assigned_to ?? $developer->id,
                'status' => $internalNote ? $ticket->status : 'waiting_restaurant',
            ])->save();

            $this->audit->recordAudit(
                'support_ticket.replied',
                'developer',
                $developer,
                $ticket->restaurant_id,
                SupportTicket::class,
                $ticket->id,
                null,
                ['is_internal_note' => $internalNote],
                $request
            );

            return $message->load('sender:id,name,email,account_scope');
        });
    }

    public function updatePlatformSetting(string $key, string $group, array $value, User $developer, Request $request): PlatformSetting
    {
        $existing = PlatformSetting::query()->where('key', $key)->first();
        $oldValue = $existing?->value;

        $setting = PlatformSetting::updateOrCreate(
            ['key' => $key],
            [
                'group' => $group,
                'value' => $value,
                'updated_by' => $developer->id,
            ]
        );

        $this->audit->recordAudit(
            'platform_setting.updated',
            'developer',
            $developer,
            null,
            PlatformSetting::class,
            $setting->id,
            $oldValue,
            $value,
            $request
        );

        return $setting;
    }
}
