<?php

namespace App\Models;

use App\Models\Concerns\BelongsToRestaurant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubscriptionItem extends Model
{
    use BelongsToRestaurant;

    protected $fillable = [
        'subscription_id',
        'restaurant_id',
        'item_type',
        'code',
        'description',
        'quantity',
        'unit_price_minor',
        'total_minor',
        'currency_code',
    ];

    protected function casts(): array
    {
        return [
            'description' => 'array',
        ];
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }
}
