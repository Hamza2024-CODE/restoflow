<?php

namespace App\Models;

use App\Models\Concerns\BelongsToRestaurant;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CashRegisterSession extends Model
{
    use BelongsToRestaurant, HasUuid;

    protected $fillable = [
        'uuid',
        'restaurant_id',
        'cash_register_id',
        'opened_by',
        'closed_by',
        'status',
        'currency_code',
        'opening_balance_minor',
        'expected_cash_minor',
        'actual_cash_minor',
        'cash_difference_minor',
        'opened_at',
        'closed_at',
        'reconciled_at',
        'closing_note',
        'closing_snapshot',
        'idempotency_key',
    ];

    protected function casts(): array
    {
        return [
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
            'reconciled_at' => 'datetime',
            'closing_snapshot' => 'array',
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

    public function cashRegister(): BelongsTo
    {
        return $this->belongsTo(CashRegister::class);
    }

    public function opener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(CashRegisterTransaction::class)->orderBy('id');
    }
}
