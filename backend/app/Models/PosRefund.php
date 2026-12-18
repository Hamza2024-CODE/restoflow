<?php

namespace App\Models;

use App\Models\Concerns\BelongsToRestaurant;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PosRefund extends Model
{
    use BelongsToRestaurant, HasUuid;

    protected $fillable = [
        'uuid',
        'restaurant_id',
        'order_id',
        'payment_id',
        'cash_register_session_id',
        'requested_by',
        'approved_by',
        'processed_by',
        'refund_number',
        'status',
        'refund_type',
        'payment_method',
        'currency_code',
        'amount_minor',
        'tax_reversed_minor',
        'service_reversed_minor',
        'is_manual_settlement',
        'reason',
        'rejection_reason',
        'items_snapshot',
        'idempotency_key',
        'approved_at',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'is_manual_settlement' => 'boolean',
            'items_snapshot' => 'array',
            'approved_at' => 'datetime',
            'processed_at' => 'datetime',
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

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
