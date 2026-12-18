<?php

namespace App\Models;

use App\Models\Concerns\BelongsToRestaurant;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Append-only financial ledger entry. Updating or deleting ledger rows is forbidden
 * at both the service and ORM boundaries; adjustments must use compensating entries.
 */
class CashRegisterTransaction extends Model
{
    use BelongsToRestaurant, HasUuid;

    public const UPDATED_AT = null;

    protected $fillable = [
        'uuid',
        'restaurant_id',
        'cash_register_id',
        'cash_register_session_id',
        'order_id',
        'payment_id',
        'refund_id',
        'actor_id',
        'type',
        'payment_method',
        'direction',
        'affects_drawer',
        'amount_minor',
        'balance_after_minor',
        'currency_code',
        'reason',
        'reference',
        'metadata',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'affects_drawer' => 'boolean',
            'metadata' => 'array',
            'occurred_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('Cash register ledger entries are immutable and cannot be modified.');
        });

        static::deleting(function (): void {
            throw new LogicException('Cash register ledger entries are immutable and cannot be deleted.');
        });
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(CashRegisterSession::class, 'cash_register_session_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function refund(): BelongsTo
    {
        return $this->belongsTo(PosRefund::class, 'refund_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
