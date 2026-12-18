<?php

namespace Tests\Feature\Pos;

use App\Enums\PaymentStatus;
use App\Models\CashRegister;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\RestaurantSetting;
use App\Models\RestaurantTable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PosPaymentTest extends TestCase
{
    use RefreshDatabase;

    private Restaurant $restaurant;

    private string $token;

    private string $sessionUuid;

    private Product $product;

    private RestaurantTable $table;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->restaurant = Restaurant::query()->where('slug', 'dar-el-yasmine')->firstOrFail();

        RestaurantSetting::withoutGlobalScopes()
            ->where('restaurant_id', $this->restaurant->id)
            ->update(['tax_rate_bps' => 0, 'service_charge_bps' => 0, 'pos_allow_partial_payment' => true]);

        $register = CashRegister::withoutGlobalScopes()->where('restaurant_id', $this->restaurant->id)->firstOrFail();
        $this->product = Product::withoutGlobalScopes()->where('restaurant_id', $this->restaurant->id)->firstOrFail();
        $this->table = RestaurantTable::withoutGlobalScopes()->where('restaurant_id', $this->restaurant->id)->firstOrFail();

        $this->token = $this->postJson('/api/v1/auth/login', [
            'email' => 'pos.cashier@elyasmine.local',
            'password' => 'CashierStrong!2026#',
            'client_app' => 'web',
        ])->assertOk()->json('token');

        $this->sessionUuid = $this->withToken($this->token)
            ->postJson("/api/v1/restaurant/pos/registers/{$register->uuid}/open", ['opening_balance_minor' => 0])
            ->assertCreated()
            ->json('data.uuid');
    }

    public function test_deferred_partial_and_subsequent_payment_collection_with_currency_and_pan_guards(): void
    {
        $total = (int) $this->product->base_price_minor;
        $firstInstallment = intdiv($total, 2);
        $remainder = $total - $firstInstallment;

        // 1. Place unpaid dine-in tab
        $orderRes = $this->withToken($this->token)
            ->postJson('/api/v1/restaurant/pos/checkout', [
                'order_type' => 'dine_in',
                'table_id' => $this->table->id,
                'register_session_uuid' => $this->sessionUuid,
                'defer_payment' => true,
                'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
            ])
            ->assertCreated()
            ->assertJsonPath('data.payment_status', PaymentStatus::UNPAID->value);

        $orderUuid = $orderRes->json('data.uuid');

        // 2. Reject wrong currency payment
        $this->withToken($this->token)
            ->postJson("/api/v1/restaurant/pos/orders/{$orderUuid}/payments", [
                'register_session_uuid' => $this->sessionUuid,
                'payments' => [['method' => 'cash', 'amount_minor' => $firstInstallment, 'currency_code' => 'EUR']],
            ])
            ->assertStatus(422);

        // 3. Reject full card PAN storage attempt
        $this->withToken($this->token)
            ->postJson("/api/v1/restaurant/pos/orders/{$orderUuid}/payments", [
                'register_session_uuid' => $this->sessionUuid,
                'payments' => [['method' => 'manual_card', 'amount_minor' => $firstInstallment, 'external_reference' => '4111222233334444']],
            ])
            ->assertStatus(422);

        // 4. Collect partial cash installment
        $this->withToken($this->token)
            ->postJson("/api/v1/restaurant/pos/orders/{$orderUuid}/payments", [
                'register_session_uuid' => $this->sessionUuid,
                'payments' => [['method' => 'cash', 'amount_minor' => $firstInstallment, 'received_minor' => $firstInstallment]],
            ])
            ->assertCreated()
            ->assertJsonPath('data.paid_minor', $firstInstallment)
            ->assertJsonPath('data.payment_status', PaymentStatus::PENDING->value);

        // 5. Reject overpayment above remaining balance
        $this->withToken($this->token)
            ->postJson("/api/v1/restaurant/pos/orders/{$orderUuid}/payments", [
                'register_session_uuid' => $this->sessionUuid,
                'payments' => [['method' => 'manual_card', 'amount_minor' => $remainder + 500]],
            ])
            ->assertStatus(422);

        // 6. Settle remaining balance via manual_card -> status paid + manual settlement metadata honored
        $finalRes = $this->withToken($this->token)
            ->postJson("/api/v1/restaurant/pos/orders/{$orderUuid}/payments", [
                'register_session_uuid' => $this->sessionUuid,
                'payments' => [['method' => 'manual_card', 'amount_minor' => $remainder, 'external_reference' => 'AUTH-9091']],
            ])
            ->assertCreated()
            ->assertJsonPath('data.paid_minor', $total)
            ->assertJsonPath('data.payment_status', PaymentStatus::PAID->value);

        $this->assertFalse($finalRes->json('data.payments.1.metadata.is_authenticated_online_payment'));
        $this->assertSame('manual_external_card_terminal', $finalRes->json('data.payments.1.metadata.settlement_type'));
    }
}
