<?php

namespace App\Models;

use App\Models\Concerns\BelongsToRestaurant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class CreditNoteItem extends Model
{
    use BelongsToRestaurant;

    protected $fillable = [
        'restaurant_id',
        'credit_note_id',
        'invoice_item_id',
        'product_name',
        'variation_name',
        'quantity',
        'unit_price_minor',
        'tax_reversed_minor',
        'line_total_minor',
    ];

    protected function casts(): array
    {
        return [
            'product_name' => 'array',
            'variation_name' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('Issued credit note line items are immutable.');
        });

        static::deleting(function (): void {
            throw new LogicException('Issued credit note line items cannot be deleted.');
        });
    }

    public function creditNote(): BelongsTo
    {
        return $this->belongsTo(CreditNote::class);
    }
}
