<?php

namespace Tests\Feature\Kitchen;

use App\Enums\QrType;
use App\Models\Category;
use App\Models\Product;
use App\Models\QrCode;
use App\Models\Restaurant;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KitchenStationManagementTest extends TestCase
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

    public function test_station_crud_and_deduplicated_category_product_routing(): void
    {
        $listRes = $this->withToken($this->token)
            ->getJson('/api/v1/restaurant/kitchen/stations')
            ->assertOk();

        $codes = collect($listRes->json('data'))->pluck('code')->all();
        $this->assertContains('GENERAL', $codes);

        // Create PIZZA station
        $createRes = $this->withToken($this->token)
            ->postJson('/api/v1/restaurant/kitchen/stations', [
                'code' => 'PIZZA',
                'name' => ['en' => 'Wood Oven Pizza', 'fr' => 'Four a Pizza', 'ar' => 'فرن البيتزا'],
                'color' => '#F59E0B',
                'icon' => 'Flame',
            ])
            ->assertCreated();

        $pizzaUuid = $createRes->json('data.uuid');
        $pizzaId = $createRes->json('data.id');

        // Duplicate active code must fail cleanly with 422
        $this->withToken($this->token)
            ->postJson('/api/v1/restaurant/kitchen/stations', [
                'code' => 'PIZZA',
                'name' => ['en' => 'Duplicate Pizza'],
            ])
            ->assertStatus(422);

        $category = Category::withoutGlobalScopes()->where('restaurant_id', $this->restaurant->id)->firstOrFail();
        $product = Product::withoutGlobalScopes()->where('restaurant_id', $this->restaurant->id)->firstOrFail();

        // Duplicate IDs inside request body should deduplicate cleanly
        $this->withToken($this->token)
            ->putJson("/api/v1/restaurant/kitchen/stations/{$pizzaUuid}/assignments", [
                'category_ids' => [$category->id, $category->id],
                'product_ids' => [$product->id, $product->id],
            ])
            ->assertOk()
            ->assertJsonPath('data.categories_count', 1)
            ->assertJsonPath('data.products_count', 1);

        $this->assertSame($pizzaId, $category->fresh()->kitchen_station_id);
        $this->assertSame($pizzaId, $product->fresh()->kitchen_station_id);

        // Delete PIZZA clears references safely without cascading deletion of products/categories
        $this->withToken($this->token)
            ->deleteJson("/api/v1/restaurant/kitchen/stations/{$pizzaUuid}")
            ->assertOk();

        $this->assertNull($category->fresh()->kitchen_station_id);
        $this->assertNull($product->fresh()->kitchen_station_id);
    }

    public function test_guest_checkout_resolves_station_and_falls_back_to_general(): void
    {
        $pizzaRes = $this->withToken($this->token)
            ->postJson('/api/v1/restaurant/kitchen/stations', [
                'code' => 'DESSERT',
                'name' => ['en' => 'Dessert Bar', 'fr' => 'Patisserie', 'ar' => 'قسم الحلويات'],
                'color' => '#EC4899',
            ])
            ->assertCreated();

        $products = Product::withoutGlobalScopes()
            ->where('restaurant_id', $this->restaurant->id)
            ->take(2)
            ->get();

        $assignedProduct = $products[0];
        $unassignedProduct = $products[1];

        $this->withToken($this->token)
            ->putJson("/api/v1/restaurant/kitchen/stations/{$pizzaRes->json('data.uuid')}/assignments", [
                'category_ids' => [],
                'product_ids' => [$assignedProduct->id],
            ])
            ->assertOk();

        Category::withoutGlobalScopes()->where('restaurant_id', $this->restaurant->id)->update(['kitchen_station_id' => null]);
        Product::withoutGlobalScopes()->where('id', $unassignedProduct->id)->update(['kitchen_station_id' => null]);

        $qr = QrCode::withoutGlobalScopes()
            ->where('restaurant_id', $this->restaurant->id)
            ->where('qr_type', QrType::TABLE->value)
            ->firstOrFail();

        $checkout = $this->postJson('/api/v1/public/orders', [
            'qr_token' => $qr->token,
            'order_type' => 'dine_in',
            'customer_name' => 'Karim Benali',
            'customer_phone' => '+213555001122',
            'items' => [
                ['product_uuid' => $assignedProduct->uuid, 'quantity' => 1],
                ['product_uuid' => $unassignedProduct->uuid, 'quantity' => 1],
            ],
        ])->assertCreated();

        $orderUuid = $checkout->json('data.uuid');

        $board = $this->withToken($this->token)
            ->getJson('/api/v1/restaurant/kitchen/board')
            ->assertOk();

        $ticket = collect($board->json('data.columns.new'))->firstWhere('uuid', $orderUuid);
        $this->assertNotNull($ticket);

        $stationsByCode = collect($ticket['items'])->pluck('station.code');
        $this->assertContains('DESSERT', $stationsByCode->all());
        $this->assertContains('GENERAL', $stationsByCode->all());
    }
}
