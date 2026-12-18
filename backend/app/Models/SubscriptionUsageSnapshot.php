<?php

namespace App\Models;

use App\Models\Concerns\BelongsToRestaurant;
use Illuminate\Database\Eloquent\Model;

class SubscriptionUsageSnapshot extends Model
{
    use BelongsToRestaurant;

    public $timestamps = false;

    protected $fillable = [
        'subscription_id',
        'restaurant_id',
        'billing_cycle_id',
        'menus_used',
        'products_used',
        'staff_used',
        'tables_used',
        'orders_count',
        'captured_at',
    ];

    protected function casts(): array
    {
        return [
            'captured_at' => 'datetime',
        ];
    }
}
