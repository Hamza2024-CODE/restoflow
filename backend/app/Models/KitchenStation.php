<?php

namespace App\Models;

use App\Models\Concerns\BelongsToRestaurant;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class KitchenStation extends Model
{
    use BelongsToRestaurant, HasUuid, SoftDeletes;

    protected $fillable = [
        'uuid',
        'restaurant_id',
        'code',
        'name',
        'color',
        'icon',
        'is_default',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'name' => 'array',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function categories(): HasMany
    {
        return $this->hasMany(Category::class, 'kitchen_station_id');
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'kitchen_station_id');
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class, 'kitchen_station_id');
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
}
