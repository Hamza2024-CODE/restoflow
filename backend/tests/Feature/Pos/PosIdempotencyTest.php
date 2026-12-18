<?php

namespace Tests\Feature\Pos;

use App\Models\CashRegister;
use App\Models\CashRegisterSession;
use App\Models\Order;
use App\Models\PosRefund;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\RestaurantSetting;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PosIdempotencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_idempotency_keys_deduplicate_checkout_register_open_and_refunds(): void
    {
        $this->seed(DatabaseSeeder::class);
        $restaurant = Restaurant::query()->where('slug', 'dar-el-yasmine')->firstOrFail();

        RestaurantSetting::withoutGlobalScopes()
            ->where('restaurant_id', $restaurant->id)
            ->update(['tax_rate_bps' => 0, 'service_charge_bps' => 0]);

        $register = CashRegister::withoutGlobalScopes()->where('restaurant_id', $restaurant->id)->firstOrFail();
        $product = Product::withoutGlobalScopes()->where('restaurant_id', $restaurant->id)->firstOrFail();
        $price = (int) $product->base_price_minor;

        $ownerToken = $this->postJson('/api/v1/auth/login', [
            'email' => 'owner@elyasmine.local',
            'password' => 'OwnerStrong!2026#',
            'client_app' => 'web',
        ])->assertOk()->json('token');

        // 1. Register open idempotency
        $openKey = 'idem-open-001';
        $open1 = $this->withToken($ownerToken)
            ->withHeader('Idempotency-Key', $openKey)
            ->postJson("/api/v1/restaurant/pos/registers/{$register->uuid}/open", ['opening_balance_minor' => 10000])
            ->assertCreated();
        $open2 = $this->withToken($ownerToken)
            ->withHeader('Idempotency-Key', $openKey)
            ->postJson("/api/v1/restaurant/pos/registers/{$register->uuid}/open", ['opening_balance_minor' => 10000])
            ->assertCreated();
        $this->assertSame($open1->json('data.uuid'), $open2->json('data.uuid'));
        $sessionUuid = $open1->json('data.uuid');

        // Conflicting payload with same open idempotency key -> 409
        $this->withToken($ownerToken)
            ->withHeader('Idempotency-Key', $openKey)
            ->postJson("/api/v1/restaurant/pos/registers/{$register->uuid}/open", ['opening_balance_minor' => 99999])
            ->assertStatus(409);

        // 2. POS Checkout idempotency
        $checkoutPayload = [
            'order_type' => 'takeaway',
            'register_session_uuid' => $sessionUuid,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount_minor' => $price]],
        ];

        $co1 = $this->withToken($ownerToken)
            ->withHeader('Idempotency-Key', 'idem-pos-co-01')
            ->postJson('/api/v1/restaurant/pos/checkout', $checkoutPayload)
            ->assertCreated()
            ->assertJsonPath('idempotent_replay', false);

        $co2 = $this->withToken($ownerToken)
            ->withHeader('Idempotency-Key', 'idem-pos-co-01')
            ->postJson('/api/v1/restaurant/pos/checkout', $checkoutPayload)
            ->assertOk()
            ->assertJsonPath('idempotent_replay', true);

        $this->assertSame($co1->json('data.uuid'), $co2->json('data.uuid'));
        $this->assertSame(1, Order::withoutGlobalScopes()->where('restaurant_id', $restaurant->id)->count());

        // Drawer only incremented once: 10000 + price
        $session = CashRegisterSession::withoutGlobalScopes()->where('uuid', $sessionUuid)->firstOrFail();
        $this->assertSame(10000 + $price, (int) $session->expected_cash_minor);

        // 3. Refund idempotency
        $orderUuid = $co1->json('data.uuid');
        $ref1 = $this->withToken($ownerToken)
            ->withHeader('Idempotency-Key', 'idem-ref-01')
            ->postJson("/api/v1/restaurant/pos/orders/{$orderUuid}/refunds", [
                'refund_type' => 'full',
                'register_session_uuid' => $sessionUuid,
                'reason' => 'Duplicate retry safety',
            ])
            ->assertCreated()
            ->assertJsonPath('idempotent_replay', false);

        $ref2 = $this->withToken($ownerToken)
            ->withHeader('Idempotency-Key', 'idem-ref-01')
            ->postJson("/api/v1/restaurant/pos/orders/{$orderUuid}/refunds", [
                'refund_type' => 'full',
                'register_session_uuid' => $sessionUuid,
                'reason' => 'Duplicate retry safety',
            ])
            ->assertOk()
            ->assertJsonPath('idempotent_replay', true);

        $this->assertSame($ref1->json('data.uuid'), $ref2->json('data.uuid'));
        $this->assertSame(1, PosRefund::withoutGlobalScopes()->where('restaurant_id', $restaurant->id)->count());
    }
}
