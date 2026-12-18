<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentStatus;
use App\Models\Concerns\BelongsToRestaurant;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Order extends Model
{
    use BelongsToRestaurant, HasUuid, SoftDeletes;

    protected $fillable = [
        'uuid',
        'restaurant_id',
        'customer_id',
        'table_id',
        'qr_code_id',
        'menu_id',
        'discount_id',
        'order_number',
        'tracking_token',
        'idempotency_key',
        'idempotency_hash',
        'order_type',
        'source',
        'status',
        'priority',
        'priority_score',
        'priority_reason',
        'customer_name',
        'customer_phone',
        'table_label_snapshot',
        'currency_code',
        'currency_minor_unit_snapshot',
        'tax_inclusive_snapshot',
        'tax_rate_bps_snapshot',
        'service_charge_bps_snapshot',
        'subtotal_minor',
        'discount_minor',
        'tax_minor',
        'service_charge_minor',
        'total_minor',
        'paid_minor',
        'refunded_minor',
        'change_due_minor',
        'payment_method',
        'payment_status',
        'customer_notes',
        'kitchen_notes',
        'rejection_reason',
        'estimated_prep_minutes',
        'kitchen_received_at',
        'accepted_at',
        'preparing_at',
        'ready_at',
        'completed_at',
        'delay_minutes',
        'is_delayed',
        'kds_updated_at',
        'cancelled_at',
        'handled_by',
        'cashier_id',
        'cash_register_id',
        'cash_register_session_id',
        'locale',
    ];

    protected function casts(): array
    {
        return [
            'order_type' => OrderType::class,
            'status' => OrderStatus::class,
            'payment_status' => PaymentStatus::class,
            'tax_inclusive_snapshot' => 'boolean',
            'kitchen_received_at' => 'datetime',
            'accepted_at' => 'datetime',
            'preparing_at' => 'datetime',
            'ready_at' => 'datetime',
            'completed_at' => 'datetime',
            'is_delayed' => 'boolean',
            'kds_updated_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function table(): BelongsTo
    {
        return $this->belongsTo(RestaurantTable::class, 'table_id');
    }

    public function qrCode(): BelongsTo
    {
        return $this->belongsTo(QrCode::class, 'qr_code_id');
    }

    public function menu(): BelongsTo
    {
        return $this->belongsTo(Menu::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)->orderBy('changed_at');
    }

    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(PosRefund::class)->latest('id');
    }

    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cashier_id');
    }

    public function cashRegister(): BelongsTo
    {
        return $this->belongsTo(CashRegister::class);
    }

    public function cashRegisterSession(): BelongsTo
    {
        return $this->belongsTo(CashRegisterSession::class);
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
}
