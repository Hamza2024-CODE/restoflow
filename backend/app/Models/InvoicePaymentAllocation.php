<?php

namespace App\Models;

use App\Models\Concerns\BelongsToRestaurant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class InvoicePaymentAllocation extends Model
{
    use BelongsToRestaurant;

    protected $fillable = [
        'restaurant_id',
        'invoice_id',
        'payment_id',
        'allocated_minor',
        'currency_code',
        'payment_method',
        'allocated_at',
    ];

    protected function casts(): array
    {
        return [
            'allocated_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('Invoice payment allocations are immutable.');
        });

        static::deleting(function (): void {
            throw new LogicException('Invoice payment allocations cannot be deleted.');
        });
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
