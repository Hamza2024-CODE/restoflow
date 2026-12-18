<?php

namespace Tests\Feature\Kitchen;

use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Models\KitchenStation;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Restaurant;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class KitchenBoardApiTest extends TestCase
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

    private function createOrderWithItem(
        OrderStatus $status,
        string $orderType = 'dine_in',
        string $priority = 'normal',
        ?KitchenStation $station = null,
        bool $delayed = false,
        int $offsetSeconds = 0
    ): Order {
        $received = now()->subMinutes($delayed ? 25 : 2)->subSeconds($offsetSeconds);
        $order = Order::create([
            'restaurant_id' => $this->restaurant->id,
            'order_number' => 'KDS-'.strtoupper(Str::random(6)),
            'tracking_token' => bin2hex(random_bytes(32)),
            'order_type' => $orderType,
            'status' => $status,
            'priority' => $priority,
            'priority_score' => $priority === 'urgent' ? 400 : ($priority === 'high' ? 200 : 100),
            'customer_name' => 'Guest '.Str::random(4),
            'table_label_snapshot' => $orderType === 'dine_in' ? 'T-04' : null,
            'subtotal_minor' => 150000,
            'discount_minor' => 0,
            'tax_minor' => 0,
            'service_charge_minor' => 0,
            'total_minor' => 150000,
            'estimated_prep_minutes' => 15,
            'kitchen_received_at' => $received,
            'accepted_at' => $status === OrderStatus::ACCEPTED ? $received->addMinute() : null,
            'preparing_at' => $status === OrderStatus::PREPARING || $status === OrderStatus::READY ? $received->addMinute() : null,
            'ready_at' => $status === OrderStatus::READY ? now() : null,
            'completed_at' => $status === OrderStatus::COMPLETED ? now() : null,
            'cancelled_at' => $status === OrderStatus::CANCELLED ? now() : null,
            'kds_updated_at' => now(),
            'created_at' => $received,
        ]);

        OrderItem::create([
            'restaurant_id' => $this->restaurant->id,
            'order_id' => $order->id,
            'kitchen_station_id' => $station?->id,
            'product_name_snapshot' => ['en' => 'Signature Platter', 'fr' => 'Plat Signature', 'ar' => 'طبق خاص'],
            'station_name_snapshot' => $station?->name,
            'unit_price_minor' => 150000,
            'extras_unit_minor' => 0,
            'quantity' => 1,
            'line_total_minor' => 150000,
            'kitchen_status' => $status === OrderStatus::READY ? 'completed' : ($status === OrderStatus::PREPARING ? 'preparing' : 'pending'),
            'requires_kitchen' => true,
        ]);

        return $order;
    }

    public function test_board_returns_active_columns_excludes_finished_orders_and_supports_filters(): void
    {
        $grill = KitchenStation::withoutGlobalScopes()
            ->where('restaurant_id', $this->restaurant->id)
            ->where('code', 'GRILL')
            ->firstOrFail();

        $general = KitchenStation::withoutGlobalScopes()
            ->where('restaurant_id', $this->restaurant->id)
            ->where('code', 'GENERAL')
            ->firstOrFail();

        $newOrder = $this->createOrderWithItem(OrderStatus::PENDING, OrderType::DINE_IN->value, 'urgent', $grill);
        $confirmedOrder = $this->createOrderWithItem(OrderStatus::ACCEPTED, OrderType::TAKEAWAY->value, 'normal', $general);
        $prepOrder = $this->createOrderWithItem(OrderStatus::PREPARING, OrderType::PICKUP->value, 'high', $grill, true);
        $readyOrder = $this->createOrderWithItem(OrderStatus::READY, OrderType::DINE_IN->value, 'normal', null);
        $completedOrder = $this->createOrderWithItem(OrderStatus::COMPLETED, OrderType::DINE_IN->value, 'normal', $grill);
        $cancelledOrder = $this->createOrderWithItem(OrderStatus::CANCELLED, OrderType::DINE_IN->value, 'normal', $grill);

        $res = $this->withToken($this->token)
            ->getJson('/api/v1/restaurant/kitchen/board')
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'board_version',
                    'server_now',
                    'transport' => ['driver', 'poll_interval_seconds', 'sound_enabled', 'sound_profile'],
                    'statistics' => ['active_total', 'new_count', 'confirmed_count', 'preparing_count', 'ready_count', 'delayed_count', 'urgent_count'],
                    'stations',
                    'columns' => ['new', 'confirmed', 'preparing', 'ready'],
                ],
            ]);

        $newUuids = collect($res->json('data.columns.new'))->pluck('uuid')->all();
        $confirmedUuids = collect($res->json('data.columns.confirmed'))->pluck('uuid')->all();
        $prepUuids = collect($res->json('data.columns.preparing'))->pluck('uuid')->all();
        $readyUuids = collect($res->json('data.columns.ready'))->pluck('uuid')->all();

        $this->assertContains($newOrder->uuid, $newUuids);
        $this->assertContains($confirmedOrder->uuid, $confirmedUuids);
        $this->assertContains($prepOrder->uuid, $prepUuids);
        $this->assertContains($readyOrder->uuid, $readyUuids);

        $allReturned = array_merge($newUuids, $confirmedUuids, $prepUuids, $readyUuids);
        $this->assertNotContains($completedOrder->uuid, $allReturned);
        $this->assertNotContains($cancelledOrder->uuid, $allReturned);

        // Station filter: GRILL sees newOrder and prepOrder
        $grillRes = $this->withToken($this->token)
            ->getJson('/api/v1/restaurant/kitchen/board?station_uuid='.$grill->uuid)
            ->assertOk();
        $this->assertCount(1, $grillRes->json('data.columns.new'));
        $this->assertCount(0, $grillRes->json('data.columns.confirmed'));
        $this->assertCount(1, $grillRes->json('data.columns.preparing'));

        // General station fallback picks up null station items (readyOrder + confirmedOrder)
        $generalRes = $this->withToken($this->token)
            ->getJson('/api/v1/restaurant/kitchen/board?station_uuid='.$general->uuid)
            ->assertOk();
        $this->assertContains($readyOrder->uuid, collect($generalRes->json('data.columns.ready'))->pluck('uuid')->all());

        // Order type filter
        $this->withToken($this->token)
            ->getJson('/api/v1/restaurant/kitchen/board?order_type=takeaway')
            ->assertOk()
            ->assertJsonPath('data.statistics.active_total', 1);

        // Statistics & Metrics endpoints
        $this->withToken($this->token)
            ->getJson('/api/v1/restaurant/kitchen/statistics')
            ->assertOk()
            ->assertJsonStructure(['data' => ['board_version', 'server_now', 'statistics']]);

        $this->withToken($this->token)
            ->getJson('/api/v1/restaurant/kitchen/metrics')
            ->assertOk()
            ->assertJsonStructure(['data' => ['generated_at', 'orders_by_status', 'avg_item_prep_seconds', 'stations']]);
    }

    public function test_board_handles_high_order_volume_bounded_without_n_plus_one_explosion(): void
    {
        $grill = KitchenStation::withoutGlobalScopes()
            ->where('restaurant_id', $this->restaurant->id)
            ->where('code', 'GRILL')
            ->firstOrFail();

        for ($i = 0; $i < 35; $i++) {
            $this->createOrderWithItem(OrderStatus::PREPARING, OrderType::DINE_IN->value, $i % 5 === 0 ? 'urgent' : 'normal', $grill, false, $i);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();

        $res = $this->withToken($this->token)
            ->getJson('/api/v1/restaurant/kitchen/board?limit=25')
            ->assertOk();

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertLessThanOrEqual(25, $res->json('data.statistics.active_total'));
        // Constant query count via eager loading (settings, stations, orders, items, item station, table, etc.)
        $this->assertLessThan(20, count($queries));
    }
}
