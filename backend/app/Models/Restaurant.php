<?php

namespace App\Models;

use App\Enums\RestaurantStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Restaurant extends Model
{
    use HasFactory, HasUuid, SoftDeletes;

    protected $fillable = [
        'uuid',
        'slug',
        'name',
        'translations',
        'legal_name',
        'logo_path',
        'cover_path',
        'email',
        'phone',
        'secondary_phone',
        'website',
        'address_line',
        'city',
        'state_province',
        'postal_code',
        'country_code',
        'commercial_register_number',
        'tax_id_number',
        'currency_code',
        'currency_minor_unit',
        'default_locale',
        'timezone',
        'status',
        'approved_at',
        'approved_by',
        'rejection_reason',
        'suspended_at',
        'suspension_reason',
        'opening_hours',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'translations' => 'array',
            'status' => RestaurantStatus::class,
            'approved_at' => 'datetime',
            'suspended_at' => 'datetime',
            'opening_hours' => 'array',
            'metadata' => 'array',
        ];
    }

    public function settings(): HasOne
    {
        return $this->hasOne(RestaurantSetting::class);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(RestaurantMembership::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function activeSubscription(): HasOne
    {
        return $this->hasOne(Subscription::class)
            ->whereIn('status', [
                SubscriptionStatus::ACTIVE->value,
                SubscriptionStatus::APPROVED->value,
                SubscriptionStatus::TRIAL->value,
                SubscriptionStatus::GRACE_PERIOD->value,
                SubscriptionStatus::PAST_DUE->value,
            ])
            ->latestOfMany('id');
    }

    public function menus(): HasMany
    {
        return $this->hasMany(Menu::class);
    }

    public function categories(): HasMany
    {
        return $this->hasMany(Category::class)->orderBy('sort_order');
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class)->orderBy('sort_order');
    }

    public function tables(): HasMany
    {
        return $this->hasMany(RestaurantTable::class)->orderBy('sort_order');
    }

    public function qrCodes(): HasMany
    {
        return $this->hasMany(QrCode::class);
    }

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    public function discounts(): HasMany
    {
        return $this->hasMany(Discount::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function cashRegisters(): HasMany
    {
        return $this->hasMany(CashRegister::class);
    }

    public function cashRegisterSessions(): HasMany
    {
        return $this->hasMany(CashRegisterSession::class);
    }

    public function posRefunds(): HasMany
    {
        return $this->hasMany(PosRefund::class);
    }

    public function supportTickets(): HasMany
    {
        return $this->hasMany(SupportTicket::class);
    }

    public function approvedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function isOperational(): bool
    {
        return $this->status?->isOperational() ?? false;
    }
}
