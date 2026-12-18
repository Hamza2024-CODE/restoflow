<?php

namespace App\Models;

use App\Models\Concerns\BelongsToRestaurant;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends Model
{
    use BelongsToRestaurant, HasUuid;

    protected $fillable = [
        'uuid',
        'restaurant_id',
        'order_id',
        'issued_by',
        'invoice_number',
        'invoice_type',
        'document_status',
        'issued_at',
        'currency_code',
        'currency_minor_unit',
        'subtotal_minor',
        'discount_minor',
        'tax_minor',
        'service_charge_minor',
        'total_minor',
        'paid_minor',
        'remaining_minor',
        'credited_minor',
        'original_invoice_id',
        'sequence_year',
        'sequence_number',
        'payment_method',
        'payment_status',
        'locale',
        'restaurant_snapshot',
        'customer_snapshot',
        'tax_breakdown',
        'payment_snapshot',
        'legal_snapshot',
        'pdf_path',
        'format_template',
        'pdf_hash_sha256',
        'is_immutable',
    ];

    protected function casts(): array
    {
        return [
            'issued_at' => 'datetime',
            'restaurant_snapshot' => 'array',
            'customer_snapshot' => 'array',
            'tax_breakdown' => 'array',
            'payment_snapshot' => 'array',
            'legal_snapshot' => 'array',
            'is_immutable' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (self $invoice): void {
            if (! $invoice->getOriginal('is_immutable')) {
                return;
            }

            $allowedOperationalFields = [
                'pdf_path',
                'format_template',
                'pdf_hash_sha256',
                'document_status',
                'credited_minor',
                'paid_minor',
                'remaining_minor',
                'payment_status',
                'payment_snapshot',
                'updated_at',
            ];

            $dirty = array_keys($invoice->getDirty());
            $disallowed = array_diff($dirty, $allowedOperationalFields);
            if ($disallowed !== []) {
                throw new \LogicException('Issued invoices are immutable; use a credit note for corrections. Disallowed attributes: '.implode(', ', $disallowed));
            }
        });

        static::deleting(function (): void {
            throw new \LogicException('Issued customer invoices cannot be deleted; issue a credit note instead.');
        });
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

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function originalInvoice(): BelongsTo
    {
        return $this->belongsTo(self::class, 'original_invoice_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function creditNotes(): HasMany
    {
        return $this->hasMany(CreditNote::class)->latest('id');
    }

    public function paymentAllocations(): HasMany
    {
        return $this->hasMany(InvoicePaymentAllocation::class);
    }
}
