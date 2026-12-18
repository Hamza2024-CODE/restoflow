<?php

namespace Tests\Feature\Pos;

use App\Models\CashRegister;
use App\Models\CashRegisterSession;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\RestaurantSetting;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PosSplitPaymentTest extends TestCase
{
    use RefreshDatabase;

    public function test_split_payment_cash_plus_card_records_drawer_cash_only_for_cash_portion(): void
    {
        $this->seed(DatabaseSeeder::class);
        $restaurant = Restaurant::query()->where('slug', 'dar-el-yasmine')->firstOrFail();

        RestaurantSetting::withoutGlobalScopes()
            ->where('restaurant_id', $restaurant->id)
            ->update(['tax_rate_bps' => 0, 'service_charge_bps' => 0]);

        $register = CashRegister::withoutGlobalScopes()->where('restaurant_id', $restaurant->id)->firstOrFail();
        $product = Product::withoutGlobalScopes()->where('restaurant_id', $restaurant->id)->firstOrFail();
        $product->forceFill(['base_price_minor' => 80000])->save(); // 800.00 DZD

        $token = $this->postJson('/api/v1/auth/login', [
            'email' => 'pos.cashier@elyasmine.local',
            'password' => 'CashierStrong!2026#',
            'client_app' => 'web',
        ])->assertOk()->json('token');

        $sessionUuid = $this->withToken($token)
            ->postJson("/api/v1/restaurant/pos/registers/{$register->uuid}/open", ['opening_balance_minor' => 10000])
            ->assertCreated()
            ->json('data.uuid');

        // Cash 50000 (tendered 60000 -> change 10000) + Manual Card 30000 = 80000
        $res = $this->withToken($token)
            ->postJson('/api/v1/restaurant/pos/checkout', [
                'order_type' => 'takeaway',
                'register_session_uuid' => $sessionUuid,
                'items' => [['product_id' => $product->id, 'quantity' => 1]],
                'payments' => [
                    ['method' => 'cash', 'amount_minor' => 50000, 'received_minor' => 60000],
                    ['method' => 'manual_card', 'amount_minor' => 30000, 'external_reference' => 'CIB-4421'],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('data.payment_method', 'split')
            ->assertJsonPath('data.paid_minor', 80000)
            ->assertJsonPath('data.change_due_minor', 10000);

        $this->assertCount(2, $res->json('data.payments'));

        // Drawer expected cash must increase ONLY by the applied cash (50000), NOT card (30000)
        // Expected drawer: 10000 opening + 50000 cash = 60000
        $session = CashRegisterSession::withoutGlobalScopes()->where('uuid', $sessionUuid)->firstOrFail();
        $this->assertSame(60000, (int) $session->expected_cash_minor);
    }
}
