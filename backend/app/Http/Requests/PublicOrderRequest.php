<?php

namespace App\Http\Requests;

use App\Enums\OrderType;
use App\Enums\SupportedLocale;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PublicOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $isCheckout = $this->routeIs('api.v1.public.orders.store');

        return [
            // Explicitly prohibit tampered tenant, table, or client monetary overrides
            'restaurant_id' => ['prohibited'],
            'table_id' => ['prohibited'],
            'subtotal_minor' => ['prohibited'],
            'discount_minor' => ['prohibited'],
            'tax_minor' => ['prohibited'],
            'service_charge_minor' => ['prohibited'],
            'total_minor' => ['prohibited'],
            'unit_price_minor' => ['prohibited'],
            'items.*.unit_price_minor' => ['prohibited'],
            'items.*.line_total_minor' => ['prohibited'],
            'items.*.price_minor' => ['prohibited'],

            'qr_token' => ['nullable', 'string', 'size:64'],
            'restaurant_slug' => ['required_without:qr_token', 'nullable', 'string', 'max:140'],
            'menu_slug' => ['nullable', 'string', 'max:140'],
            'order_type' => ['nullable', Rule::in(array_map(fn (OrderType $t) => $t->value, OrderType::cases()))],

            'customer_name' => [$isCheckout ? 'required' : 'nullable', 'string', 'min:2', 'max:120'],
            'customer_phone' => ['nullable', 'string', 'min:6', 'max:32'],
            'customer_notes' => ['nullable', 'string', 'max:500'],
            'coupon_code' => ['nullable', 'string', 'max:64'],
            'payment_method' => ['nullable', Rule::in(['cash', 'online'])],
            'locale' => ['nullable', Rule::in(SupportedLocale::values())],
            'idempotency_key' => ['nullable', 'string', 'min:8', 'max:80'],

            'items' => ['required', 'array', 'min:1', 'max:60'],
            'items.*.product_uuid' => ['required_without:items.*.product_id', 'nullable', 'string', 'max:64'],
            'items.*.product_id' => ['required_without:items.*.product_uuid', 'nullable', 'integer', 'min:1'],
            'items.*.variation_id' => ['nullable', 'integer', 'min:1'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:50'],
            'items.*.notes' => ['nullable', 'string', 'max:240'],
            'items.*.extras' => ['nullable', 'array', 'max:20'],
            'items.*.extras.*.extra_id' => ['required_without:items.*.extras.*.id', 'nullable', 'integer', 'min:1'],
            'items.*.extras.*.id' => ['required_without:items.*.extras.*.extra_id', 'nullable', 'integer', 'min:1'],
            'items.*.extras.*.quantity' => ['nullable', 'integer', 'min:1', 'max:10'],
        ];
    }
}
