<?php

namespace App\Models;

use App\Models\Concerns\BelongsToRestaurant;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PosHeldCart extends Model
{
    use BelongsToRestaurant, HasUuid;

    protected $fillable = [
        'uuid',
        'restaurant_id',
        'cashier_id',
        'table_id',
        'label',
        'order_type',
        'cart_payload',
    ];

    protected function casts(): array
    {
        return [
            'cart_payload' => 'array',
        ];
    }

    public function resolveRouteBinding($value, $field = null)
    {
        return $this->newQuery()
            ->when(
                is_numeric($value),
                fn ($q) => $q->where('id', (int) $value),
                fn ($q) => $q->where('uuid', $value)
            )
            ->firstOrFail();
    }

    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cashier_id');
    }

    public function table(): BelongsTo
    {
        return $this->belongsTo(RestaurantTable::class, 'table_id');
    }
}
