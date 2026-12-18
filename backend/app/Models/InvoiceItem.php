<?php

namespace App\Models;

use App\Models\Concerns\BelongsToRestaurant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoiceItem extends Model
{
    use BelongsToRestaurant;

    protected $fillable = [
        'restaurant_id',
        'invoice_id',
        'order_item_id',
        'product_name',
        'variation_name',
        'quantity',
        'credited_quantity',
        'unit_price_minor',
        'unit_extras_minor',
        'extras_snapshot',
        'tax_rate_bps',
        'tax_minor',
        'line_total_minor',
        'credited_minor',
    ];

    protected function casts(): array
    {
        return [
            'product_name' => 'array',
            'variation_name' => 'array',
            'extras_snapshot' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (self $item): void {
            $allowedFields = ['credited_quantity', 'credited_minor', 'updated_at'];
            $dirty = array_keys($item->getDirty());
            $disallowed = array_diff($dirty, $allowedFields);
            if ($disallowed !== []) {
                throw new \LogicException('Issued invoice line items are immutable: '.implode(', ', $disallowed));
            }
        });

        static::deleting(function (): void {
            throw new \LogicException('Issued invoice line items cannot be deleted.');
        });
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }
}
