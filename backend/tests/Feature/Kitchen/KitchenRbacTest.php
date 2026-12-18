<?php

namespace Tests\Feature\Kitchen;

use App\Enums\MembershipStatus;
use App\Enums\OrderStatus;
use App\Models\KitchenStation;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Restaurant;
use App\Models\RestaurantMembership;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KitchenRbacTest extends TestCase
{
    use RefreshDatabase;

    private Restaurant $restaurant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->restaurant = Restaurant::query()->where('slug', 'dar-el-yasmine')->firstOrFail();
    }

    private function tokenForRole(string $roleName): string
    {
        $role = Role::query()->where('name', $roleName)->firstOrFail();
        $user = User::factory()->create();
        RestaurantMembership::create([
            'restaurant_id' => $this->restaurant->id,
            'user_id' => $user->id,
            'role_id' => $role->id,
            'status' => MembershipStatus::ACTIVE,
        ]);

        return $user->createToken("rbac-{$roleName}", ["tenant:{$this->restaurant->id}"])->plainTextToken;
    }

    private function spawnOrder(): array
    {
        $order = Order::create([
            'restaurant_id' => $this->restaurant->id,
            'order_number' => 'RBAC-'.random_int(1000, 9999),
            'tracking_token' => bin2hex(random_bytes(32)),
            'order_type' => 'dine_in',
            'status' => OrderStatus::PENDING,
            'priority' => 'normal',
            'customer_name' => 'Guest RBAC',
            'subtotal_minor' => 50000,
            'total_minor' => 50000,
            'kitchen_received_at' => now(),
            'kds_updated_at' => now(),
        ]);

        $item = OrderItem::create([
            'restaurant_id' => $this->restaurant->id,
            'order_id' => $order->id,
            'product_name_snapshot' => ['en' => 'Shawarma'],
            'unit_price_minor' => 50000,
            'quantity' => 1,
            'line_total_minor' => 50000,
            'kitchen_status' => 'completed',
            'completed_at' => now(),
        ]);

        return [$order, $item];
    }

    public function test_kds_rbac_matrix_across_roles(): void
    {
        [$order, $item] = $this->spawnOrder();
        $station = KitchenStation::withoutGlobalScopes()->where('restaurant_id', $this->restaurant->id)->firstOrFail();

        // 1. Unauthenticated -> 401
        $this->getJson('/api/v1/restaurant/kitchen/board')->assertUnauthorized();
        $this->postJson("/api/v1/restaurant/kitchen/orders/{$order->uuid}/start")->assertUnauthorized();

        // 2. Platform owner blocked from tenant KDS endpoints -> 403
        $dev = User::query()->where('email', 'developer@restaurantos.local')->firstOrFail();
        $devToken = $dev->createToken('dev-rbac', ['platform:access'])->plainTextToken;
        $this->withToken($devToken)
            ->withHeader('X-Restaurant-Id', (string) $this->restaurant->id)
            ->getJson('/api/v1/restaurant/kitchen/board')
            ->assertForbidden();

        // 3. Cashier: strictly read-only kitchen visibility (board, statistics, stations OK; mutations & metrics FORBIDDEN)
        $this->app['auth']->forgetGuards();
        $cashierToken = $this->tokenForRole('cashier');
        $this->withToken($cashierToken)->getJson('/api/v1/restaurant/kitchen/board')->assertOk();
        $this->withToken($cashierToken)->getJson('/api/v1/restaurant/kitchen/stations')->assertOk();
        $this->withToken($cashierToken)->getJson('/api/v1/restaurant/kitchen/metrics')->assertForbidden();
        $this->withToken($cashierToken)->postJson("/api/v1/restaurant/kitchen/orders/{$order->uuid}/start")->assertForbidden();
        $this->withToken($cashierToken)->postJson("/api/v1/restaurant/kitchen/orders/{$order->uuid}/cancel", ['reason' => 'No'])->assertForbidden();
        $this->withToken($cashierToken)->postJson("/api/v1/restaurant/kitchen/items/{$item->id}/reopen")->assertForbidden();
        $this->withToken($cashierToken)->postJson('/api/v1/restaurant/kitchen/stations', [
            'code' => 'CASH', 'name' => ['en' => 'Nope'],
        ])->assertForbidden();

        // 4. Kitchen staff: can view board/stations, operate items/orders; FORBIDDEN from station admin, cancel, reopen, metrics
        $this->app['auth']->forgetGuards();
        $staffToken = $this->tokenForRole('kitchen_staff');
        $this->withToken($staffToken)->getJson('/api/v1/restaurant/kitchen/board')->assertOk();
        $this->withToken($staffToken)->getJson('/api/v1/restaurant/kitchen/stations')->assertOk();
        $this->withToken($staffToken)->getJson('/api/v1/restaurant/kitchen/metrics')->assertForbidden();
        $this->withToken($staffToken)->postJson("/api/v1/restaurant/kitchen/orders/{$order->uuid}/confirm")->assertOk();
        $this->withToken($staffToken)->postJson("/api/v1/restaurant/kitchen/items/{$item->id}/reopen")->assertForbidden();
        $this->withToken($staffToken)->postJson("/api/v1/restaurant/kitchen/orders/{$order->uuid}/cancel", ['reason' => 'No'])->assertForbidden();
        $this->withToken($staffToken)->putJson("/api/v1/restaurant/kitchen/stations/{$station->uuid}", ['color' => '#10B981'])->assertForbidden();

        // 5. Kitchen manager: full kitchen ops (stations, metrics, reopen, cancel)
        $this->app['auth']->forgetGuards();
        $kitchenMgrToken = $this->tokenForRole('kitchen_manager');
        $this->withToken($kitchenMgrToken)->getJson('/api/v1/restaurant/kitchen/metrics')->assertOk();
        $this->withToken($kitchenMgrToken)->postJson('/api/v1/restaurant/kitchen/stations', [
            'code' => 'PASTRY', 'name' => ['en' => 'Pastry'],
        ])->assertCreated();
        $this->withToken($kitchenMgrToken)->postJson("/api/v1/restaurant/kitchen/items/{$item->id}/reopen")->assertOk();
        $this->withToken($kitchenMgrToken)->postJson("/api/v1/restaurant/kitchen/orders/{$order->uuid}/cancel", ['reason' => 'Manager cancel'])->assertOk();
    }
}
