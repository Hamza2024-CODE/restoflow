<?php

namespace Tests\Feature\Kitchen;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
use App\Models\Restaurant;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KitchenConcurrencyTest extends TestCase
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

    public function test_competing_and_duplicate_kitchen_mutations_never_corrupt_state_or_history(): void
    {
        $order = Order::create([
            'restaurant_id' => $this->restaurant->id,
            'order_number' => 'CONC-888',
            'tracking_token' => bin2hex(random_bytes(32)),
            'order_type' => 'dine_in',
            'status' => OrderStatus::PENDING,
            'priority' => 'normal',
            'customer_name' => 'Concurrency Guest',
            'subtotal_minor' => 120000,
            'total_minor' => 120000,
            'estimated_prep_minutes' => 15,
            'kitchen_received_at' => now(),
            'kds_updated_at' => now(),
        ]);

        $item = OrderItem::create([
            'restaurant_id' => $this->restaurant->id,
            'order_id' => $order->id,
            'product_name_snapshot' => ['en' => 'Mixed Grill'],
            'unit_price_minor' => 120000,
            'quantity' => 1,
            'line_total_minor' => 120000,
            'kitchen_status' => 'pending',
            'requires_kitchen' => true,
        ]);

        // Competing startOrder twice -> first succeeds, second cleanly returns 422 with single preparing history entry
        $this->withToken($this->token)->postJson("/api/v1/restaurant/kitchen/orders/{$order->uuid}/start")->assertOk();
        $this->withToken($this->token)->postJson("/api/v1/restaurant/kitchen/orders/{$order->uuid}/start")->assertStatus(422);

        // Start item idempotently when already auto-started by startOrder does NOT duplicate order_status_history
        $this->withToken($this->token)->postJson("/api/v1/restaurant/kitchen/items/{$item->id}/start")->assertOk();
        $this->assertSame(
            1,
            OrderStatusHistory::withoutGlobalScopes()
                ->where('order_id', $order->id)
                ->where('to_status', OrderStatus::PREPARING->value)
                ->count()
        );

        // Competing completeItem twice -> second fails 422 without modifying original completed_at/duration
        $this->withToken($this->token)->postJson("/api/v1/restaurant/kitchen/items/{$item->id}/complete")->assertOk();
        $firstCompletedAt = $item->fresh()->completed_at?->toIso8601String();
        $this->withToken($this->token)->postJson("/api/v1/restaurant/kitchen/items/{$item->id}/complete")->assertStatus(422);
        $this->assertSame($firstCompletedAt, $item->fresh()->completed_at?->toIso8601String());

        // Ready once, ready twice -> second rejected cleanly with 422
        $this->withToken($this->token)->postJson("/api/v1/restaurant/kitchen/orders/{$order->uuid}/ready")->assertOk();
        $this->withToken($this->token)->postJson("/api/v1/restaurant/kitchen/orders/{$order->uuid}/ready")->assertStatus(422);
    }
}
