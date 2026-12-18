<?php

namespace App\Models;

use App\Models\Concerns\BelongsToRestaurant;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class BillingCycle extends Model
{
    use BelongsToRestaurant, HasUuid;

    protected $fillable = [
        'uuid',
        'subscription_id',
        'restaurant_id',
        'plan_id',
        'billing_cycle',
        'period_start',
        'period_end',
        'status',
        'amount_minor',
        'tax_minor',
        'total_minor',
        'currency_code',
        'attempt_count',
        'next_retry_at',
        'idempotency_key',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'next_retry_at' => 'datetime',
        ];
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function platformInvoice(): HasOne
    {
        return $this->hasOne(PlatformInvoice::class);
    }
}
