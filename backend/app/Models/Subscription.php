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
        'status',
        'billing_cycle',
        'activation_method',
        'price_minor',
        'currency_code',
        'starts_at',
        'ends_at',
        'trial_ends_at',
        'cancelled_at',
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
            'trial_ends_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'approved_at' => 'datetime',
            'plan_snapshot' => 'array',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SubscriptionPayment::class);
    }

    public function isCurrentlyValid(): bool
    {
        if (! $this->status?->allowsOperations()) {
            return false;
        }

        if ($this->ends_at !== null && $this->ends_at->isPast()) {
            return false;
        }

        return true;
    }
}
