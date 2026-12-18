<?php

namespace App\Models;

use App\Models\Concerns\BelongsToRestaurant;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * Immutable Corrective Credit Note. Once issued, credit notes cannot be edited or deleted.
 */
class CreditNote extends Model
{
    use BelongsToRestaurant, HasUuid;

    protected $fillable = [
        'uuid',
        'restaurant_id',
        'invoice_id',
        'pos_refund_id',
        'issued_by',
        'approved_by',
        'credit_note_number',
        'original_invoice_number',
        'credit_type',
        'status',
        'currency_code',
        'currency_minor_unit',
        'locale',
        'subtotal_reversed_minor',
        'tax_reversed_minor',
        'service_reversed_minor',
        'total_credited_minor',
        'reason',
        'restaurant_snapshot',
        'customer_snapshot',
        'legal_snapshot',
        'pdf_path',
        'pdf_hash_sha256',
        'issued_at',
    ];

    protected function casts(): array
    {
        return [
            'restaurant_snapshot' => 'array',
            'customer_snapshot' => 'array',
            'legal_snapshot' => 'array',
            'issued_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (self $note): void {
            $dirty = array_keys($note->getDirty());
            $wasPending = $note->getOriginal('status') === 'pending_approval';
            $allowed = ['pdf_path', 'pdf_hash_sha256', 'updated_at'];
            if ($wasPending) {
                $allowed = array_merge($allowed, ['status', 'approved_by', 'credit_note_number', 'issued_at']);
            }
            if (array_diff($dirty, $allowed) !== []) {
                throw new LogicException('Issued credit notes are financially immutable and cannot be modified.');
            }
        });

        static::deleting(function (): void {
            throw new LogicException('Issued credit notes are permanent accounting records and cannot be deleted.');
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

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function posRefund(): BelongsTo
    {
        return $this->belongsTo(PosRefund::class, 'pos_refund_id');
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(CreditNoteItem::class)->orderBy('id');
    }
}
