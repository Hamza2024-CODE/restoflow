<?php

namespace App\Models;

use App\Models\Concerns\BelongsToRestaurant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MenuVersion extends Model
{
    use BelongsToRestaurant;

    protected $fillable = [
        'restaurant_id',
        'menu_id',
        'version_number',
        'config_json',
        'change_summary',
        'created_by',
        'is_published',
    ];

    protected function casts(): array
    {
        return [
            'config_json' => 'array',
            'is_published' => 'boolean',
        ];
    }

    public function menu(): BelongsTo
    {
        return $this->belongsTo(Menu::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
