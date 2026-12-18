<?php

namespace App\Models;

use App\Enums\SubscriptionStatus;
use App\Models\Concerns\BelongsToRestaurant;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Subscription extends Model
{
    use BelongsToRestaurant, HasUuid;

    protected $fillable = [
        'uuid',
        'restaurant_id',
        'plan_id',
        'pending_plan_id',
        'status',
        'billing_cycle',
        'pending_billing_cycle',
        'scheduled_change_at',
        'activation_method',
        'price_minor',
        'currency_code',
        'starts_at',
        'ends_at',
        'past_due_at',
        'grace_ends_at',
        'trial_ends_at',
        'cancelled_at',
        'auto_renew',
        'billing_retry_count',
        'last_retry_at',
        'next_billing_at',
        'approved_by',
        'approved_at',
        'notes',
        'plan_snapshot',
    ];

    protected function casts(): array
    {
        return [
            'status' => SubscriptionStatus::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'past_due_at' => 'datetime',
            'grace_ends_at' => 'datetime',
            'trial_ends_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'scheduled_change_at' => 'datetime',
            'last_retry_at' => 'datetime',
            'next_billing_at' => 'datetime',
            'approved_at' => 'datetime',
            'auto_renew' => 'boolean',
            'plan_snapshot' => 'array',
        ];
    }

    public function resolveRouteBinding($value, $field = null): ?self
    {
        if ($field !== null) {
            return $this->where($field, $value)->first();
        }

        return is_numeric($value)
            ? $this->where('id', (int) $value)->first()
            : $this->where('uuid', (string) $value)->first();
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function pendingPlan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'pending_plan_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SubscriptionPayment::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(SubscriptionItem::class);
    }

    public function billingCycles(): HasMany
    {
        return $this->hasMany(BillingCycle::class)->latest('id');
    }

    public function platformInvoices(): HasMany
    {
        return $this->hasMany(PlatformInvoice::class)->latest('id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(SubscriptionEvent::class)->latest('id');
    }

    public function usageSnapshots(): HasMany
    {
        return $this->hasMany(SubscriptionUsageSnapshot::class)->latest('id');
    }

    public function isCurrentlyValid(): bool
    {
        if (! $this->status?->allowsOperations()) {
            return false;
        }

        if ($this->status === SubscriptionStatus::GRACE_PERIOD) {
            return $this->grace_ends_at === null || $this->grace_ends_at->isFuture();
        }

        if ($this->status === SubscriptionStatus::TRIAL) {
            return $this->trial_ends_at === null || $this->trial_ends_at->isFuture();
        }

        if ($this->status === SubscriptionStatus::PAST_DUE) {
            return ($this->ends_at !== null && $this->ends_at->isFuture())
                || ($this->grace_ends_at !== null && $this->grace_ends_at->isFuture());
        }

        if ($this->ends_at !== null && $this->ends_at->isPast()) {
            return $this->grace_ends_at !== null && $this->grace_ends_at->isFuture();
        }

        return true;
    }
}
