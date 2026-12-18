<?php

namespace Tests\Feature\Pos;

use App\Models\CashRegister;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\RestaurantSetting;
use App\Models\RestaurantTable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PosConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_concurrent_table_assignment_and_duplicate_register_close_or_open_are_blocked(): void
    {
        $this->seed(DatabaseSeeder::class);
        $restaurant = Restaurant::query()->where('slug', 'dar-el-yasmine')->firstOrFail();

        RestaurantSetting::withoutGlobalScopes()
            ->where('restaurant_id', $restaurant->id)
            ->update(['tax_rate_bps' => 0, 'service_charge_bps' => 0]);

        $register = CashRegister::withoutGlobalScopes()->where('restaurant_id', $restaurant->id)->firstOrFail();
        $product = Product::withoutGlobalScopes()->where('restaurant_id', $restaurant->id)->firstOrFail();
        $table = RestaurantTable::withoutGlobalScopes()->where('restaurant_id', $restaurant->id)->where('status', 'available')->firstOrFail();

        $token = $this->postJson('/api/v1/auth/login', [
            'email' => 'pos.cashier@elyasmine.local',
            'password' => 'CashierStrong!2026#',
            'client_app' => 'web',
        ])->assertOk()->json('token');

        // Open shift once -> 201; competing open without matching idempotency key -> 409
        $sessionUuid = $this->withToken($token)
            ->postJson("/api/v1/restaurant/pos/registers/{$register->uuid}/open", ['opening_balance_minor' => 5000])
            ->assertCreated()
            ->json('data.uuid');

        $this->withToken($token)
            ->postJson("/api/v1/restaurant/pos/registers/{$register->uuid}/open", ['opening_balance_minor' => 5000])
            ->assertStatus(409);

        // First dine-in sale claims table -> 201 & sets table occupied; competing sale on same available table expectation fails 422
        $price = (int) $product->base_price_minor;
        $this->withToken($token)
            ->postJson('/api/v1/restaurant/pos/checkout', [
                'order_type' => 'dine_in',
                'table_id' => $table->id,
                'register_session_uuid' => $sessionUuid,
                'items' => [['product_id' => $product->id, 'quantity' => 1]],
                'payments' => [['method' => 'cash', 'amount_minor' => $price]],
            ])
            ->assertCreated();

        $this->withToken($token)
            ->postJson('/api/v1/restaurant/pos/checkout', [
                'order_type' => 'dine_in',
                'table_id' => $table->id,
                'register_session_uuid' => $sessionUuid,
                'items' => [['product_id' => $product->id, 'quantity' => 1]],
                'payments' => [['method' => 'cash', 'amount_minor' => $price]],
            ])
            ->assertStatus(422);
    }
}
