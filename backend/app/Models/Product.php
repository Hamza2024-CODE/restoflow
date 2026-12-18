<?php

namespace App\Models;

use App\Models\Concerns\BelongsToRestaurant;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use BelongsToRestaurant, HasFactory, HasUuid, SoftDeletes;

    protected $fillable = [
        'uuid',
        'restaurant_id',
        'category_id',
        'kitchen_station_id',
        'sku',
        'name',
        'description',
        'base_price_minor',
        'compare_at_price_minor',
        'prep_time_minutes',
        'calories',
        'allergens',
        'tags',
        'model_3d_path',
        'model_3d_poster_path',
        'model_3d_config',
        'is_available',
        'is_featured',
        'sort_order',
        'availability_schedule',
    ];

    protected function casts(): array
    {
        return [
            'name' => 'array',
            'description' => 'array',
            'allergens' => 'array',
            'tags' => 'array',
            'model_3d_config' => 'array',
            'is_available' => 'boolean',
            'is_featured' => 'boolean',
            'availability_schedule' => 'array',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('sort_order');
    }

    public function variations(): HasMany
    {
        return $this->hasMany(ProductVariation::class)->orderBy('sort_order');
    }

    public function extras(): HasMany
    {
        return $this->hasMany(ProductExtra::class)->orderBy('sort_order');
    }

    public function kitchenStation(): BelongsTo
    {
        return $this->belongsTo(KitchenStation::class, 'kitchen_station_id');
    }
}
