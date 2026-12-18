<?php

namespace App\Models;

use App\Models\Concerns\BelongsToRestaurant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductExtra extends Model
{
    use BelongsToRestaurant;

    protected $fillable = [
        'restaurant_id',
        'product_id',
        'extra_group_name',
        'name',
        'price_minor',
        'max_quantity',
        'is_available',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'extra_group_name' => 'array',
            'name' => 'array',
            'is_available' => 'boolean',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
