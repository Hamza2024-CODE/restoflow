<?php

namespace Tests\Feature\Kitchen;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Restaurant;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KitchenItemWorkflowTest extends TestCase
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

    public function test_item_start_complete_duplicate_guard_and_authorized_reopen_flow(): void
    {
        $order = Order::create([
            'restaurant_id' => $this->restaurant->id,
            'order_number' => 'ITM-101',
            'tracking_token' => bin2hex(random_bytes(32)),
            'order_type' => 'takeaway',
            'status' => OrderStatus::PENDING,
            'priority' => 'normal',
            'priority_score' => 100,
            'customer_name' => 'Salima',
            'subtotal_minor' => 90000,
            'total_minor' => 90000,
            'estimated_prep_minutes' => 12,
            'kitchen_received_at' => now(),
            'kds_updated_at' => now(),
        ]);

        $item = OrderItem::create([
            'restaurant_id' => $this->restaurant->id,
            'order_id' => $order->id,
            'product_name_snapshot' => ['en' => 'Couscous Royal'],
            'unit_price_minor' => 90000,
            'quantity' => 1,
            'line_total_minor' => 90000,
            'kitchen_status' => 'pending',
            'requires_kitchen' => true,
        ]);

        // Start item automatically advances pending order -> preparing once
        $this->withToken($this->token)
            ->postJson("/api/v1/restaurant/kitchen/items/{$item->id}/start")
            ->assertOk()
            ->assertJsonPath('data.kitchen_status', 'preparing');

        $this->assertSame(OrderStatus::PREPARING, $order->fresh()->status);
        $this->assertNotNull($item->fresh()->started_at);

        // Complete item sets completed_at + prep_duration_seconds
        $this->withToken($this->token)
            ->postJson("/api/v1/restaurant/kitchen/items/{$item->id}/complete")
            ->assertOk()
            ->assertJsonPath('data.kitchen_status', 'completed');

        $completedItem = $item->fresh();
        $this->assertNotNull($completedItem->completed_at);
        $this->assertGreaterThanOrEqual(1, (int) $completedItem->prep_duration_seconds);

        // Duplicate completion blocked cleanly without corrupting duration
        $this->withToken($this->token)
            ->postJson("/api/v1/restaurant/kitchen/items/{$item->id}/complete")
            ->assertStatus(422);

        // Mark parent READY, then reopen item -> parent returns cleanly to PREPARING
        $this->withToken($this->token)
            ->postJson("/api/v1/restaurant/kitchen/orders/{$order->uuid}/ready")
            ->assertOk();
        $this->assertSame(OrderStatus::READY, $order->fresh()->status);

        $this->withToken($this->token)
            ->postJson("/api/v1/restaurant/kitchen/items/{$item->id}/reopen", ['reason' => 'Replate garnish'])
            ->assertOk()
            ->assertJsonPath('data.kitchen_status', 'preparing');

        $reopened = $item->fresh();
        $this->assertNull($reopened->completed_at);
        $this->assertNull($reopened->prep_duration_seconds);
        $this->assertSame(OrderStatus::PREPARING, $order->fresh()->status);
        $this->assertNull($order->fresh()->ready_at);
    }
}
