<?php

namespace App\Models;

use App\Models\Concerns\BelongsToRestaurant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderItem extends Model
{
    use BelongsToRestaurant;

    protected $fillable = [
        'restaurant_id',
        'order_id',
        'product_id',
        'product_variation_id',
        'kitchen_station_id',
        'product_name_snapshot',
        'variation_name_snapshot',
        'station_name_snapshot',
        'unit_price_minor',
        'extras_unit_minor',
        'quantity',
        'refunded_quantity',
        'line_total_minor',
        'refunded_minor',
        'extras_snapshot',
        'notes',
        'kitchen_status',
        'requires_kitchen',
        'started_at',
        'completed_at',
        'prep_duration_seconds',
        'started_by',
        'completed_by',
    ];

    protected function casts(): array
    {
        return [
            'product_name_snapshot' => 'array',
            'variation_name_snapshot' => 'array',
            'station_name_snapshot' => 'array',
            'extras_snapshot' => 'array',
            'requires_kitchen' => 'boolean',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function variation(): BelongsTo
    {
        return $this->belongsTo(ProductVariation::class, 'product_variation_id');
    }

    public function kitchenStation(): BelongsTo
    {
        return $this->belongsTo(KitchenStation::class, 'kitchen_station_id');
    }

    public function starter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by');
    }

    public function completer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }
}
