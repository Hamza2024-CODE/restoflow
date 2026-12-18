<?php

namespace App\Models;

use App\Models\Concerns\BelongsToRestaurant;
use Illuminate\Database\Eloquent\Model;

class RestaurantSetting extends Model
{
    use BelongsToRestaurant;

    protected $fillable = [
        'restaurant_id',
        'tax_rate_bps',
        'tax_inclusive',
        'service_charge_bps',
        'order_prefix',
        'auto_accept_orders',
        'allow_dine_in',
        'allow_takeaway',
        'allow_pickup',
        'require_customer_phone',
        'kds_sound_enabled',
        'kds_sound_profile',
        'kds_auto_refresh_seconds',
        'invoice_footer_text',
        'printer_paper_width_mm',
        'supported_locales',
        'online_payment_enabled',
        'cash_payment_enabled',
        'future_modules',
    ];

    protected function casts(): array
    {
        return [
            'tax_inclusive' => 'boolean',
            'auto_accept_orders' => 'boolean',
            'allow_dine_in' => 'boolean',
            'allow_takeaway' => 'boolean',
            'allow_pickup' => 'boolean',
            'require_customer_phone' => 'boolean',
            'kds_sound_enabled' => 'boolean',
            'invoice_footer_text' => 'array',
            'supported_locales' => 'array',
            'online_payment_enabled' => 'boolean',
            'cash_payment_enabled' => 'boolean',
            'future_modules' => 'array',
        ];
    }
}
