<?php

namespace App\Models;

use App\Models\Concerns\BelongsToRestaurant;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubscriptionPayment extends Model
{
    use BelongsToRestaurant, HasUuid;

    protected $fillable = [
        'uuid',
        'subscription_id',
        'restaurant_id',
        'amount_minor',
        'currency_code',
        'payment_method',
        'status',
        'reference_number',
        'proof_file_path',
        'gateway_provider',
        'gateway_transaction_id',
        'verified_by',
        'verified_at',
        'rejection_reason',
        'submitted_at',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'verified_at' => 'datetime',
            'submitted_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }
}
