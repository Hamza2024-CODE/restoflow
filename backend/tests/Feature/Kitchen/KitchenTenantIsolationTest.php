<?php

namespace Tests\Feature\Kitchen;

use App\Enums\MembershipStatus;
use App\Enums\OrderStatus;
use App\Models\Category;
use App\Models\KitchenStation;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\RestaurantMembership;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KitchenTenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    private Restaurant $restA;

    private Restaurant $restB;

    private string $tokenA;

    private string $tokenB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->restA = Restaurant::query()->where('slug', 'dar-el-yasmine')->firstOrFail();
        $this->tokenA = $this->postJson('/api/v1/auth/login', [
            'email' => 'owner@elyasmine.local',
            'password' => 'OwnerStrong!2026#',
            'client_app' => 'web',
        ])->assertOk()->json('token');

        $ownerRole = Role::query()->where('name', 'restaurant_owner')->firstOrFail();
        $ownerB = User::factory()->create(['email' => 'owner.b@kds-iso.local']);
        $this->restB = Restaurant::factory()->create(['slug' => 'kds-isolated-b']);
        RestaurantMembership::create([
            'restaurant_id' => $this->restB->id,
            'user_id' => $ownerB->id,
            'role_id' => $ownerRole->id,
            'status' => MembershipStatus::ACTIVE,
        ]);

        $this->app['auth']->forgetGuards();
        $this->tokenB = $this->postJson('/api/v1/auth/login', [
            'email' => 'owner.b@kds-iso.local',
            'password' => 'StrongPass!2026',
            'client_app' => 'web',
        ])->assertOk()->json('token');
        $this->app['auth']->forgetGuards();
    }

    public function test_restaurant_a_cannot_access_or_mutate_restaurant_b_stations_orders_or_items(): void
    {
        $stationB = KitchenStation::create([
            'restaurant_id' => $this->restB->id,
            'code' => 'B_GRILL',
            'name' => ['en' => 'Tenant B Grill'],
            'color' => '#EF4444',
            'is_default' => false,
            'is_active' => true,
        ]);

        $catB = Category::create([
            'restaurant_id' => $this->restB->id,
            'slug' => 'b-cat',
            'name' => ['en' => 'B Category'],
        ]);

        $prodB = Product::create([
            'restaurant_id' => $this->restB->id,
            'category_id' => $catB->id,
            'slug' => 'b-prod',
            'name' => ['en' => 'B Burger'],
            'base_price_minor' => 100000,
        ]);

        $orderB = Order::create([
            'restaurant_id' => $this->restB->id,
            'order_number' => 'B-9001',
            'tracking_token' => bin2hex(random_bytes(32)),
            'order_type' => 'dine_in',
            'status' => OrderStatus::PENDING,
            'priority' => 'normal',
            'customer_name' => 'Secret B Guest',
            'subtotal_minor' => 100000,
            'total_minor' => 100000,
            'kitchen_received_at' => now(),
            'kds_updated_at' => now(),
        ]);

        $itemB = OrderItem::create([
            'restaurant_id' => $this->restB->id,
            'order_id' => $orderB->id,
            'kitchen_station_id' => $stationB->id,
            'product_name_snapshot' => ['en' => 'Secret B Burger'],
            'unit_price_minor' => 100000,
            'quantity' => 1,
            'line_total_minor' => 100000,
        ]);

        // 1. Restaurant A board never shows Restaurant B orders
        $boardA = $this->withToken($this->tokenA)
            ->getJson('/api/v1/restaurant/kitchen/board')
            ->assertOk();
        $this->assertNotContains($orderB->uuid, collect($boardA->json('data.columns.new'))->pluck('uuid')->all());

        // 2. Restaurant A cannot filter board by Restaurant B station UUID
        $this->withToken($this->tokenA)
            ->getJson('/api/v1/restaurant/kitchen/board?station_uuid='.$stationB->uuid)
            ->assertStatus(422);

        // 3. Restaurant A cannot update, delete, or assign Restaurant B station (UUID or ID)
        $this->withToken($this->tokenA)
            ->putJson("/api/v1/restaurant/kitchen/stations/{$stationB->uuid}", ['color' => '#10B981'])
            ->assertNotFound();

        $this->withToken($this->tokenA)
            ->putJson("/api/v1/restaurant/kitchen/stations/{$stationB->id}", ['color' => '#10B981'])
            ->assertNotFound();

        $this->withToken($this->tokenA)
            ->deleteJson("/api/v1/restaurant/kitchen/stations/{$stationB->uuid}")
            ->assertNotFound();

        // 4. Restaurant A cannot assign Tenant B categories or products into Tenant A station
        $stationA = KitchenStation::withoutGlobalScopes()->where('restaurant_id', $this->restA->id)->firstOrFail();
        $this->withToken($this->tokenA)
            ->putJson("/api/v1/restaurant/kitchen/stations/{$stationA->uuid}/assignments", [
                'category_ids' => [$catB->id],
                'product_ids' => [$prodB->id],
            ])
            ->assertStatus(422);

        // 5. Restaurant A cannot mutate Restaurant B orders or items
        foreach (['confirm', 'start', 'ready', 'cancel'] as $action) {
            $payload = $action === 'cancel' ? ['reason' => 'Cross-tenant probe'] : [];
            $res = $this->withToken($this->tokenA)
                ->postJson("/api/v1/restaurant/kitchen/orders/{$orderB->uuid}/{$action}", $payload);
            $this->assertContains($res->getStatusCode(), [403, 404]);
        }

        foreach (['start', 'complete', 'reopen'] as $itemAction) {
            $res = $this->withToken($this->tokenA)
                ->postJson("/api/v1/restaurant/kitchen/items/{$itemB->id}/{$itemAction}");
            $this->assertContains($res->getStatusCode(), [403, 404]);
        }

        // Tenant B order & item remain untouched
        $this->assertSame(OrderStatus::PENDING, $orderB->fresh()->status);
        $this->assertSame('pending', $itemB->fresh()->kitchen_status);
    }
}
