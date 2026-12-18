<?php

namespace App\Models;

use App\Models\Concerns\BelongsToRestaurant;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class PromotionalCampaign extends Model
{
    use BelongsToRestaurant, HasUuid, SoftDeletes;

    protected $fillable = [
        'uuid',
        'restaurant_id',
        'name',
        'description',
        'banner_image_path',
        'discount_id',
        'starts_at',
        'ends_at',
        'is_active',
        'target_channels',
    ];

    protected function casts(): array
    {
        return [
            'name' => 'array',
            'description' => 'array',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_active' => 'boolean',
            'target_channels' => 'array',
        ];
    }

    public function discount(): BelongsTo
    {
        return $this->belongsTo(Discount::class);
    }
}
