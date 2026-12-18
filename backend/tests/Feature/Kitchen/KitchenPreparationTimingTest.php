<?php

namespace Tests\Feature\Kitchen;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Restaurant;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KitchenPreparationTimingTest extends TestCase
{
    use RefreshDatabase;

    private Restaurant $restaurant;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->restaurant = Restaurant::query()->where('slug', 'dar-el-yasmine')->firstOrFail();
        $this->token = $this->postJson('/api/v1/auth/login', [
            'email' => 'owner@elyasmine.local',
            'password' => 'OwnerStrong!2026#',
            'client_app' => 'web',
        ])->assertOk()->json('token');
    }

    public function test_timestamps_survive_refresh_and_freeze_at_ready(): void
    {
        $t0 = now()->startOfSecond();
        $this->travelTo($t0);

        $order = Order::create([
            'restaurant_id' => $this->restaurant->id,
            'order_number' => 'TIME-501',
            'tracking_token' => bin2hex(random_bytes(32)),
            'order_type' => 'dine_in',
            'status' => OrderStatus::PENDING,
            'priority' => 'normal',
            'customer_name' => 'Timer Guest',
            'subtotal_minor' => 80000,
            'total_minor' => 80000,
            'estimated_prep_minutes' => 10,
            'kitchen_received_at' => $t0,
            'kds_updated_at' => $t0,
            'created_at' => $t0,
        ]);

        $item = OrderItem::create([
            'restaurant_id' => $this->restaurant->id,
            'order_id' => $order->id,
            'product_name_snapshot' => ['en' => 'Grilled Steak'],
            'unit_price_minor' => 80000,
            'quantity' => 1,
            'line_total_minor' => 80000,
            'kitchen_status' => 'pending',
            'requires_kitchen' => true,
        ]);

        // Advance +120 seconds, start prep -> sets preparing_at once
        $this->travel(120)->seconds();
        $this->withToken($this->token)
            ->postJson("/api/v1/restaurant/kitchen/orders/{$order->uuid}/start")
            ->assertOk();

        $preparingAtAfterStart = $order->fresh()->preparing_at;
        $this->assertNotNull($preparingAtAfterStart);

        // Advance another +300 seconds (total +420s), complete item (item duration ~300s) and mark order ready
        $this->travel(300)->seconds();
        $this->withToken($this->token)
            ->postJson("/api/v1/restaurant/kitchen/items/{$item->id}/complete")
            ->assertOk();

        $this->assertGreaterThanOrEqual(299, (int) $item->fresh()->prep_duration_seconds);

        $this->withToken($this->token)
            ->postJson("/api/v1/restaurant/kitchen/orders/{$order->uuid}/ready")
            ->assertOk();

        // Advance +60 minutes simulating browser refresh / long waiting in Ready column -> clock must stay frozen at 420s!
        $this->travel(60)->minutes();
        $board = $this->withToken($this->token)
            ->getJson('/api/v1/restaurant/kitchen/board')
            ->assertOk();

        $readyCard = collect($board->json('data.columns.ready'))->firstWhere('uuid', $order->uuid);
        $this->assertNotNull($readyCard);
        $this->assertSame(420, $readyCard['elapsed_waiting_seconds']);
        $this->assertSame(300, $readyCard['prep_elapsed_seconds']);
        $this->assertFalse($readyCard['is_delayed']);
    }
}
