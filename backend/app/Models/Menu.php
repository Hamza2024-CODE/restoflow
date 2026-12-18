<?php

namespace App\Models;

use App\Models\Concerns\BelongsToRestaurant;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Menu extends Model
{
    use BelongsToRestaurant, HasFactory, HasUuid, SoftDeletes;

    protected $fillable = [
        'uuid',
        'restaurant_id',
        'theme_id',
        'name',
        'slug',
        'description',
        'is_default',
        'is_active',
        'display_mode',
        'draft_config',
        'published_config',
        'published_version',
        'published_at',
        'published_by',
    ];

    protected function casts(): array
    {
        return [
            'name' => 'array',
            'description' => 'array',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
            'draft_config' => 'array',
            'published_config' => 'array',
            'published_at' => 'datetime',
        ];
    }

    public function theme(): BelongsTo
    {
        return $this->belongsTo(MenuTheme::class, 'theme_id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(MenuVersion::class)->orderByDesc('version_number');
    }

    public function categories(): HasMany
    {
        return $this->hasMany(Category::class)->orderBy('sort_order');
    }
}
