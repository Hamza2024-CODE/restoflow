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
        'product_name',
        'variation_name',
        'quantity',
        'unit_price_minor',
        'extras_snapshot',
        'line_total_minor',
    ];

    protected function casts(): array
    {
        return [
            'product_name' => 'array',
            'variation_name' => 'array',
            'extras_snapshot' => 'array',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
