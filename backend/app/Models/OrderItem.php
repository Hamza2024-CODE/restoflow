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
        'product_name_snapshot',
        'variation_name_snapshot',
        'unit_price_minor',
        'extras_unit_minor',
        'quantity',
        'line_total_minor',
        'extras_snapshot',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'product_name_snapshot' => 'array',
            'variation_name_snapshot' => 'array',
            'extras_snapshot' => 'array',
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
}
