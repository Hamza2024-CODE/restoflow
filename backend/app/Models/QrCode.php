<?php

namespace App\Models;

use App\Enums\QrType;
use App\Models\Concerns\BelongsToRestaurant;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QrCode extends Model
{
    use BelongsToRestaurant, HasUuid;

    protected $fillable = [
        'uuid',
        'restaurant_id',
        'table_id',
        'menu_id',
        'campaign_id',
        'qr_type',
        'label',
        'token',
        'target_path',
        'scan_count',
        'last_scanned_at',
        'is_active',
        'revoked_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'qr_type' => QrType::class,
            'last_scanned_at' => 'datetime',
            'is_active' => 'boolean',
            'revoked_at' => 'datetime',
        ];
    }

    public function table(): BelongsTo
    {
        return $this->belongsTo(RestaurantTable::class, 'table_id');
    }

    public function menu(): BelongsTo
    {
        return $this->belongsTo(Menu::class);
    }

    public function scanLogs(): HasMany
    {
        return $this->hasMany(QrScanLog::class);
    }
}
