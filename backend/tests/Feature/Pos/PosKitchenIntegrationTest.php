<?php

namespace Tests\Feature\Pos;

use App\Enums\OrderStatus;
use App\Models\CashRegister;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\RestaurantSetting;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PosKitchenIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_pos_checkout_creates_kds_ticket_with_station_snapshot_and_advances_on_kds_board(): void
    {
        $this->seed(DatabaseSeeder::class);
        $restaurant = Restaurant::query()->where('slug', 'dar-el-yasmine')->firstOrFail();

        RestaurantSetting::withoutGlobalScopes()
            ->where('restaurant_id', $restaurant->id)
            ->update(['tax_rate_bps' => 0, 'service_charge_bps' => 0]);

        $register = CashRegister::withoutGlobalScopes()->where('restaurant_id', $restaurant->id)->firstOrFail();
        $product = Product::withoutGlobalScopes()->where('restaurant_id', $restaurant->id)->firstOrFail();
        $price = (int) $product->base_price_minor;

        // Owner holds both POS & KDS permissions to test unified flow cleanly
        $ownerToken = $this->postJson('/api/v1/auth/login', [
            'email' => 'owner@elyasmine.local',
            'password' => 'OwnerStrong!2026#',
            'client_app' => 'web',
        ])->assertOk()->json('token');

        $sessionUuid = $this->withToken($ownerToken)
            ->postJson("/api/v1/restaurant/pos/registers/{$register->uuid}/open", ['opening_balance_minor' => 0])
            ->assertCreated()
            ->json('data.uuid');

        $checkout = $this->withToken($ownerToken)
            ->postJson('/api/v1/restaurant/pos/checkout', [
                'order_type' => 'takeaway',
                'priority' => 'urgent',
                'kitchen_notes' => 'Pack cutlery separately',
                'register_session_uuid' => $sessionUuid,
                'items' => [['product_id' => $product->id, 'quantity' => 1]],
                'payments' => [['method' => 'cash', 'amount_minor' => $price]],
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', OrderStatus::ACCEPTED->value);

        $orderUuid = $checkout->json('data.uuid');

        // Verify order immediately appears in KDS 'confirmed' column with resolved station & urgent priority
        $board = $this->withToken($ownerToken)
            ->getJson('/api/v1/restaurant/kitchen/board')
            ->assertOk();

        $ticket = collect($board->json('data.columns.confirmed'))->firstWhere('uuid', $orderUuid);
        $this->assertNotNull($ticket);
        $this->assertSame('urgent', $ticket['priority']);
        $this->assertSame('Pack cutlery separately', $ticket['kitchen_notes']);
        $this->assertNotEmpty($ticket['items'][0]['station']['code']);

        // Kitchen worker starts prep on the POS order -> moves seamlessly to KDS preparing
        $this->withToken($ownerToken)
            ->postJson("/api/v1/restaurant/kitchen/orders/{$orderUuid}/start")
            ->assertOk();
    }
}
