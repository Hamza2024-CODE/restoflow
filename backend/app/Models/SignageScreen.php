<?php

namespace App\Models;

use App\Models\Concerns\BelongsToRestaurant;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SignageScreen extends Model
{
    use BelongsToRestaurant, HasUuid;

    protected $fillable = [
        'uuid',
        'restaurant_id',
        'menu_id',
        'name',
        'code',
        'public_token',
        'resolution_preset',
        'orientation',
        'theme_preset',
        'locale',
        'slide_duration_seconds',
        'transition_style',
        'refresh_interval_seconds',
        'is_active',
        'show_prices',
        'show_qr_order_callout',
        'show_kitchen_ready_strip',
        'last_ping_at',
        'settings_json',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'show_prices' => 'boolean',
            'show_qr_order_callout' => 'boolean',
            'show_kitchen_ready_strip' => 'boolean',
            'last_ping_at' => 'datetime',
            'settings_json' => 'array',
        ];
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

    public function menu(): BelongsTo
    {
        return $this->belongsTo(Menu::class);
    }

    public function slides(): HasMany
    {
        return $this->hasMany(SignageSlide::class)->orderBy('sort_order');
    }
}
