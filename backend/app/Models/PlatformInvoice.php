<?php

namespace App\Models;

use App\Models\Concerns\BelongsToRestaurant;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Platform Subscription Invoice (B2B SaaS billing domain), isolated from restaurant customer POS invoices.
 */
class PlatformInvoice extends Model
{
    use BelongsToRestaurant, HasUuid;

    protected $fillable = [
        'uuid',
        'subscription_id',
        'billing_cycle_id',
        'restaurant_id',
        'invoice_number',
        'status',
        'currency_code',
        'currency_minor_unit',
        'locale',
        'subtotal_minor',
        'discount_minor',
        'tax_rate_bps',
        'tax_minor',
        'total_minor',
        'paid_minor',
        'remaining_minor',
        'issued_at',
        'due_at',
        'paid_at',
        'issuer_snapshot',
        'subscriber_snapshot',
        'plan_snapshot',
        'pdf_path',
        'pdf_hash_sha256',
    ];

    protected function casts(): array
    {
        return [
            'issued_at' => 'datetime',
            'due_at' => 'datetime',
            'paid_at' => 'datetime',
            'issuer_snapshot' => 'array',
            'subscriber_snapshot' => 'array',
            'plan_snapshot' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (self $inv): void {
            $dirty = array_keys($inv->getDirty());
            // Only settlement status/paid counters and PDF metadata may update after issuance
            $allowed = ['status', 'paid_minor', 'remaining_minor', 'paid_at', 'pdf_path', 'pdf_hash_sha256', 'updated_at'];
            if (array_diff($dirty, $allowed) !== []) {
                throw new LogicException('Issued platform invoices are immutable and financial totals/snapshots cannot be rewritten.');
            }
        });

        static::deleting(function (): void {
            throw new LogicException('Platform invoices are permanent financial records and cannot be deleted.');
        });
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

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function billingCycle(): BelongsTo
    {
        return $this->belongsTo(BillingCycle::class);
    }
}
