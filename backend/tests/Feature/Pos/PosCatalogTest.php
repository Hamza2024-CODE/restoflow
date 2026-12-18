<?php

namespace Tests\Feature\Pos;

use App\Models\Category;
use App\Models\Product;
use App\Models\Restaurant;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PosCatalogTest extends TestCase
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
            'email' => 'pos.cashier@elyasmine.local',
            'password' => 'CashierStrong!2026#',
            'client_app' => 'web',
        ])->assertOk()->json('token');
    }

    public function test_pos_catalog_filters_by_search_sku_category_and_availability(): void
    {
        $cat = Category::withoutGlobalScopes()->where('restaurant_id', $this->restaurant->id)->firstOrFail();
        Product::create([
            'restaurant_id' => $this->restaurant->id,
            'category_id' => $cat->id,
            'sku' => 'POS-OFF-99',
            'slug' => 'pos-unavailable-item',
            'name' => ['en' => 'Unavailable Lamb'],
            'base_price_minor' => 220000,
            'is_available' => false,
        ]);

        // All products returns catalog metadata + settings
        $res = $this->withToken($this->token)
            ->getJson('/api/v1/restaurant/pos/catalog')
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'restaurant' => ['uuid', 'name', 'currency_code', 'currency_minor_unit'],
                    'settings' => ['tax_rate_bps', 'tax_inclusive', 'pos_require_open_register'],
                    'categories',
                    'products',
                ],
            ]);

        $this->assertGreaterThan(0, count($res->json('data.products')));

        // Search by SKU finds POS-OFF-99 when available_only=0, excludes when available_only=1
        $this->withToken($this->token)
            ->getJson('/api/v1/restaurant/pos/catalog?search=POS-OFF-99')
            ->assertOk()
            ->assertJsonCount(1, 'data.products');

        $this->withToken($this->token)
            ->getJson('/api/v1/restaurant/pos/catalog?search=POS-OFF-99&available_only=1')
            ->assertOk()
            ->assertJsonCount(0, 'data.products');

        // Tables & customer lookup work cleanly
        $this->withToken($this->token)->getJson('/api/v1/restaurant/pos/tables')->assertOk();
        $this->withToken($this->token)
            ->postJson('/api/v1/restaurant/pos/customers', ['name' => 'Yacine POS', 'phone' => '+213555889900'])
            ->assertCreated();
        $this->withToken($this->token)
            ->getJson('/api/v1/restaurant/pos/customers?search=Yacine')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }
}
