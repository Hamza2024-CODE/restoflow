<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MenuTheme extends Model
{
    protected $fillable = [
        'code',
        'name',
        'description',
        'thumbnail_path',
        'is_system',
        'is_active',
        'default_schema',
    ];

    protected function casts(): array
    {
        return [
            'name' => 'array',
            'description' => 'array',
            'is_system' => 'boolean',
            'is_active' => 'boolean',
            'default_schema' => 'array',
        ];
    }

    public function menus(): HasMany
    {
        return $this->hasMany(Menu::class, 'theme_id');
    }
}
