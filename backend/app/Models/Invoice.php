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
        'invoice_number',
        'issued_at',
        'currency_code',
        'subtotal_minor',
        'discount_minor',
        'tax_minor',
        'service_charge_minor',
        'total_minor',
        'payment_method',
        'payment_status',
        'locale',
        'restaurant_snapshot',
        'customer_snapshot',
        'tax_breakdown',
        'pdf_path',
    ];

    protected function casts(): array
    {
        return [
            'issued_at' => 'datetime',
            'restaurant_snapshot' => 'array',
            'customer_snapshot' => 'array',
            'tax_breakdown' => 'array',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }
}
