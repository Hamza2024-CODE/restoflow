<?php

namespace Tests\Feature\Billing;

use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Restaurant;
use App\Models\RestaurantSetting;
use App\Models\User;
use Illuminate\Support\Str;

trait CreatesBillingTestFixtures
{
    protected function loginAs(string $email, string $password): string
    {
        return (string) $this->postJson('/api/v1/auth/login', [
            'email' => $email,
            'password' => $password,
            'client_app' => 'web',
        ])->assertOk()->json('token');
    }

    /**
     * @return array{order: Order, payment: Payment}
     */
    protected function createPaidOrder(
        Restaurant $restaurant,
        ?User $cashier = null,
        int $subtotalMinor = 200000,
        int $discountMinor = 0,
        int $taxMinor = 38000,
        int $serviceChargeMinor = 0,
        string $locale = 'en',
        string $customerName = 'Karim Benali',
        int $quantity = 2
    ): array {
        RestaurantSetting::withoutGlobalScopes()->updateOrCreate(
            ['restaurant_id' => $restaurant->id],
            [
                'tax_rate_bps' => 1900,
                'tax_inclusive' => false,
                'service_charge_bps' => 0,
                'legal_entity_form' => 'SARL',
                'statistical_id_nis' => '001122334455',
                'tax_article_number' => '16012345678',
                'share_capital_text' => '1 000 000 DZD',
                'tax_regime' => 'tva_standard',
                'invoice_prefix' => 'INV',
                'credit_note_prefix' => 'CN',
                'invoice_number_format' => '{PREFIX}-{YYYY}-{SEQ:6}',
                'invoice_footer_text' => ['en' => 'Thank you for dining with us.', 'fr' => 'Merci pour votre visite.', 'ar' => 'شكرا لزيارتكم.'],
            ]
        );

        $totalMinor = max(0, $subtotalMinor - $discountMinor + $taxMinor + $serviceChargeMinor);

        $order = Order::withoutGlobalScopes()->create([
            'uuid' => (string) Str::uuid(),
            'restaurant_id' => $restaurant->id,
            'order_number' => 'ORD-'.strtoupper(Str::random(6)),
            'tracking_token' => Str::random(32),
            'order_type' => OrderType::TAKEAWAY,
            'source' => 'pos',
            'status' => OrderStatus::COMPLETED,
            'customer_name' => $customerName,
            'customer_phone' => '+213555123456',
            'currency_code' => $restaurant->currency_code ?: 'DZD',
            'currency_minor_unit_snapshot' => 2,
            'tax_inclusive_snapshot' => false,
            'tax_rate_bps_snapshot' => 1900,
            'service_charge_bps_snapshot' => 0,
            'subtotal_minor' => $subtotalMinor,
            'discount_minor' => $discountMinor,
            'tax_minor' => $taxMinor,
            'service_charge_minor' => $serviceChargeMinor,
            'total_minor' => $totalMinor,
            'paid_minor' => $totalMinor,
            'refunded_minor' => 0,
            'change_due_minor' => 0,
            'payment_method' => 'cash',
            'payment_status' => PaymentStatus::PAID,
            'cashier_id' => $cashier?->id,
            'locale' => $locale,
            'completed_at' => now(),
        ]);

        $unitMinor = intdiv($subtotalMinor, max(1, $quantity));
        OrderItem::withoutGlobalScopes()->create([
            'restaurant_id' => $restaurant->id,
            'order_id' => $order->id,
            'product_name_snapshot' => [
                'en' => 'Grilled Lamb Platter',
                'fr' => 'Assiette Agneau Grille',
                'ar' => 'طبق لحم مشوي',
            ],
            'variation_name_snapshot' => ['en' => 'Large', 'fr' => 'Grand', 'ar' => 'كبير'],
            'unit_price_minor' => $unitMinor,
            'extras_unit_minor' => 0,
            'quantity' => $quantity,
            'refunded_quantity' => 0,
            'line_total_minor' => $subtotalMinor,
            'refunded_minor' => 0,
            'extras_snapshot' => [],
            'kitchen_status' => 'completed',
            'requires_kitchen' => true,
        ]);

        $payment = Payment::withoutGlobalScopes()->create([
            'uuid' => (string) Str::uuid(),
            'restaurant_id' => $restaurant->id,
            'order_id' => $order->id,
            'cashier_id' => $cashier?->id,
            'provider' => 'cash',
            'method' => 'cash',
            'status' => PaymentStatus::PAID,
            'amount_minor' => $totalMinor,
            'received_minor' => $totalMinor,
            'change_due_minor' => 0,
            'refunded_minor' => 0,
            'currency_code' => $order->currency_code,
            'idempotency_key' => 'pay-'.Str::random(18),
            'paid_at' => now(),
        ]);

        return ['order' => $order, 'payment' => $payment];
    }
}
