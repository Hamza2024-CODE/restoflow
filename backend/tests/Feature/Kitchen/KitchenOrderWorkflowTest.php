<?php

namespace Tests\Feature\Kitchen;

use App\Enums\MembershipStatus;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
use App\Models\Restaurant;
use App\Models\RestaurantMembership;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KitchenOrderWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private Restaurant $restaurant;

    private string $managerToken;

    private string $kitchenStaffToken;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->restaurant = Restaurant::query()->where('slug', 'dar-el-yasmine')->firstOrFail();

        $this->managerToken = $this->postJson('/api/v1/auth/login', [
            'email' => 'owner@elyasmine.local',
            'password' => 'OwnerStrong!2026#',
            'client_app' => 'web',
        ])->assertOk()->json('token');

        $staffRole = Role::query()->where('name', 'kitchen_staff')->firstOrFail();
        $staffUser = User::factory()->create(['email' => 'chef.workflow@elyasmine.local']);
        RestaurantMembership::create([
            'restaurant_id' => $this->restaurant->id,
            'user_id' => $staffUser->id,
            'role_id' => $staffRole->id,
            'status' => MembershipStatus::ACTIVE,
        ]);
        $this->kitchenStaffToken = $staffUser->createToken('kds-staff', ["tenant:{$this->restaurant->id}"])->plainTextToken;
        $this->app['auth']->forgetGuards();
    }

    private function createTwoItemOrder(): array
    {
        $order = Order::create([
            'restaurant_id' => $this->restaurant->id,
            'order_number' => 'WF-'.random_int(10000, 99999),
            'tracking_token' => bin2hex(random_bytes(32)),
            'order_type' => 'dine_in',
            'status' => OrderStatus::PENDING,
            'priority' => 'normal',
            'priority_score' => 115,
            'customer_name' => 'Amine',
            'table_label_snapshot' => 'T-02',
            'subtotal_minor' => 200000,
            'total_minor' => 200000,
            'estimated_prep_minutes' => 15,
            'kitchen_received_at' => now(),
            'kds_updated_at' => now(),
        ]);

        $item1 = OrderItem::create([
            'restaurant_id' => $this->restaurant->id,
            'order_id' => $order->id,
            'product_name_snapshot' => ['en' => 'Dish A'],
            'unit_price_minor' => 100000,
            'quantity' => 1,
            'line_total_minor' => 100000,
            'kitchen_status' => 'pending',
            'requires_kitchen' => true,
        ]);

        $item2 = OrderItem::create([
            'restaurant_id' => $this->restaurant->id,
            'order_id' => $order->id,
            'product_name_snapshot' => ['en' => 'Dish B'],
            'unit_price_minor' => 100000,
            'quantity' => 1,
            'line_total_minor' => 100000,
            'kitchen_status' => 'pending',
            'requires_kitchen' => true,
        ]);

        return [$order, $item1, $item2];
    }

    public function test_full_order_lifecycle_and_strict_ready_gate(): void
    {
        [$order, $item1, $item2] = $this->createTwoItemOrder();

        // Confirm & start
        $this->withToken($this->kitchenStaffToken)
            ->postJson("/api/v1/restaurant/kitchen/orders/{$order->uuid}/confirm")
            ->assertOk();

        $this->withToken($this->kitchenStaffToken)
            ->postJson("/api/v1/restaurant/kitchen/orders/{$order->uuid}/start")
            ->assertOk();

        // Invalid transition: confirmed/preparing cannot skip straight to deliver
        $this->withToken($this->kitchenStaffToken)
            ->postJson("/api/v1/restaurant/kitchen/orders/{$order->uuid}/deliver")
            ->assertStatus(422);

        // Complete ONLY item 1 -> must NOT automatically mark order ready
        $this->withToken($this->kitchenStaffToken)
            ->postJson("/api/v1/restaurant/kitchen/items/{$item1->id}/complete")
            ->assertOk();
        $this->assertSame(OrderStatus::PREPARING, $order->fresh()->status);

        // Attempt to mark ready while item 2 is incomplete -> 422 even if staff sends override_incomplete=true
        $this->withToken($this->kitchenStaffToken)
            ->postJson("/api/v1/restaurant/kitchen/orders/{$order->uuid}/ready", ['override_incomplete' => true])
            ->assertStatus(422);

        // Complete item 2 -> still waits for explicit ready action, then ready succeeds
        $this->withToken($this->kitchenStaffToken)
            ->postJson("/api/v1/restaurant/kitchen/items/{$item2->id}/complete")
            ->assertOk();
        $this->assertSame(OrderStatus::PREPARING, $order->fresh()->status);

        $this->withToken($this->kitchenStaffToken)
            ->postJson("/api/v1/restaurant/kitchen/orders/{$order->uuid}/ready")
            ->assertOk();
        $this->assertSame(OrderStatus::READY, $order->fresh()->status);

        // Deliver completes lifecycle
        $this->withToken($this->kitchenStaffToken)
            ->postJson("/api/v1/restaurant/kitchen/orders/{$order->uuid}/deliver")
            ->assertOk();
        $this->assertSame(OrderStatus::COMPLETED, $order->fresh()->status);

        // Status history persisted every transition
        $transitions = OrderStatusHistory::withoutGlobalScopes()
            ->where('order_id', $order->id)
            ->orderBy('id')
            ->pluck('to_status')
            ->all();

        $this->assertSame(['accepted', 'preparing', 'ready', 'completed'], $transitions);
    }

    public function test_manager_can_override_incomplete_ready_and_cancel_with_audit(): void
    {
        [$order] = $this->createTwoItemOrder();

        $this->withToken($this->managerToken)
            ->postJson("/api/v1/restaurant/kitchen/orders/{$order->uuid}/start")
            ->assertOk();

        $this->withToken($this->managerToken)
            ->postJson("/api/v1/restaurant/kitchen/orders/{$order->uuid}/ready", ['override_incomplete' => true])
            ->assertOk();

        $this->assertSame(OrderStatus::READY, $order->fresh()->status);
        $this->assertSame(
            0,
            OrderItem::withoutGlobalScopes()->where('order_id', $order->id)->where('kitchen_status', '!=', 'completed')->count()
        );

        // Cancellation with second order
        [$cancelOrder] = $this->createTwoItemOrder();
        $this->withToken($this->managerToken)
            ->postJson("/api/v1/restaurant/kitchen/orders/{$cancelOrder->uuid}/cancel", ['reason' => 'Out of lamb'])
            ->assertOk();
        $this->assertSame(OrderStatus::CANCELLED, $cancelOrder->fresh()->status);
    }
}
