<?php

namespace App\Models;

use App\Models\Concerns\BelongsToRestaurant;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class CashRegister extends Model
{
    use BelongsToRestaurant, HasUuid, SoftDeletes;

    protected $fillable = [
        'uuid',
        'restaurant_id',
        'code',
        'name',
        'location',
        'is_active',
        'requires_shift',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'name' => 'array',
            'is_active' => 'boolean',
            'requires_shift' => 'boolean',
            'metadata' => 'array',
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

    public function sessions(): HasMany
    {
        return $this->hasMany(CashRegisterSession::class)->latest('id');
    }

    public function openSession(): HasOne
    {
        return $this->hasOne(CashRegisterSession::class)->where('status', 'open');
    }
}
