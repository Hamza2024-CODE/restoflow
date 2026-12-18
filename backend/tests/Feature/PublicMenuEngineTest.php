<?php

namespace Tests\Feature;

use App\Enums\MembershipStatus;
use App\Enums\RestaurantStatus;
use App\Models\Category;
use App\Models\Menu;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\RestaurantMembership;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicMenuEngineTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_public_menu_api_renders_published_menu_and_hides_private_fields(): void
    {
        $res = $this->getJson('/api/v1/public/menus/dar-el-yasmine')
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'restaurant' => ['slug', 'name', 'currency_code', 'currency_minor_unit', 'default_locale'],
                    'menu' => ['uuid', 'slug', 'name', 'display_mode', 'published_version', 'config'],
                    'available_menus',
                    'categories',
                    'seo' => ['title', 'description', 'canonical_url'],
                ],
            ]);

        $restaurantData = $res->json('data.restaurant');
        $this->assertArrayNotHasKey('id', $restaurantData);
        $this->assertArrayNotHasKey('email', $restaurantData);
        $this->assertArrayNotHasKey('commercial_register_number', $restaurantData);
        $this->assertArrayNotHasKey('tax_identifier', $restaurantData);
        $this->assertArrayNotHasKey('audit_logs', $res->json('data'));
        $this->assertNotEmpty($res->json('data.categories'));
    }

    public function test_public_menu_respects_menu_specific_visibility_and_ordering(): void
    {
        $rest = Restaurant::query()->where('slug', 'dar-el-yasmine')->firstOrFail();
        $owner = User::query()->where('email', 'owner@elyasmine.local')->firstOrFail();
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => $owner->email,
            'password' => 'OwnerStrong!2026#',
            'client_app' => 'web',
        ])->assertOk()->json('token');

        $menu = Menu::withoutGlobalScopes()->where('restaurant_id', $rest->id)->firstOrFail();
        $categories = Category::withoutGlobalScopes()->where('restaurant_id', $rest->id)->orderBy('id')->get();
        $products = Product::withoutGlobalScopes()->where('restaurant_id', $rest->id)->orderBy('id')->get();

        $hiddenCategory = $categories[0];
        $visibleCategory = $categories[1];

        $this->withToken($token)
            ->withHeader('X-Restaurant-Id', (string) $rest->id)
            ->patchJson('/api/v1/restaurant/menus/'.$menu->id.'/catalog-order', [
                'categories' => [
                    ['category_id' => $visibleCategory->id, 'sort_order' => 1, 'is_visible' => true],
                    ['category_id' => $hiddenCategory->id, 'sort_order' => 2, 'is_visible' => false],
                ],
                'products' => $products->map(fn (Product $p, int $idx) => [
                    'product_id' => $p->id,
                    'sort_order' => $idx + 1,
                    'is_visible' => $p->category_id === $visibleCategory->id,
                    'is_featured' => false,
                ])->all(),
            ])
            ->assertOk();

        $public = $this->getJson('/api/v1/public/menus/'.$rest->slug.'/'.$menu->slug)
            ->assertOk()
            ->json('data.categories');

        $returnedCatIds = collect($public)->pluck('id')->all();
        $this->assertContains($visibleCategory->id, $returnedCatIds);
        $this->assertNotContains($hiddenCategory->id, $returnedCatIds);
    }

    public function test_unpublished_archived_suspended_and_out_of_schedule_menus_return_404(): void
    {
        $ownerRole = Role::query()->where('name', 'restaurant_owner')->firstOrFail();
        $owner = User::factory()->create(['email' => 'pub.b@menu.test']);
        $rest = Restaurant::factory()->create(['slug' => 'public-test-b']);
        RestaurantMembership::create([
            'restaurant_id' => $rest->id,
            'user_id' => $owner->id,
            'role_id' => $ownerRole->id,
            'status' => MembershipStatus::ACTIVE,
        ]);

        $token = $this->postJson('/api/v1/auth/login', [
            'email' => 'pub.b@menu.test',
            'password' => 'StrongPass!2026',
            'client_app' => 'web',
        ])->assertOk()->json('token');

        $menu = $this->withToken($token)
            ->withHeader('X-Restaurant-Id', (string) $rest->id)
            ->postJson('/api/v1/restaurant/menus', [
                'name' => ['en' => 'Dinner Menu'],
                'slug' => 'dinner-menu',
            ])
            ->assertCreated()
            ->json('data');

        // Draft menu is never accessible publicly
        $this->getJson('/api/v1/public/menus/'.$rest->slug.'/dinner-menu')->assertNotFound();

        // Publish then restrict schedule to an impossible time window
        $this->withToken($token)
            ->withHeader('X-Restaurant-Id', (string) $rest->id)
            ->postJson('/api/v1/restaurant/menus/'.$menu['id'].'/publish')
            ->assertOk();

        $this->getJson('/api/v1/public/menus/'.$rest->slug.'/dinner-menu')->assertOk();

        $this->withToken($token)
            ->withHeader('X-Restaurant-Id', (string) $rest->id)
            ->patchJson('/api/v1/restaurant/menus/'.$menu['id'].'/draft', [
                'availability_schedule' => [
                    'enabled' => true,
                    'days' => ['monday'],
                    'start' => '23:58',
                    'end' => '23:57',
                ],
            ])
            ->assertOk();

        $this->getJson('/api/v1/public/menus/'.$rest->slug.'/dinner-menu')->assertNotFound();

        // Clear schedule, then test suspended restaurant rejection
        Menu::withoutGlobalScopes()->where('id', $menu['id'])->update(['availability_schedule' => null]);
        $rest->update(['status' => RestaurantStatus::SUSPENDED]);

        $this->getJson('/api/v1/public/menus/'.$rest->slug.'/dinner-menu')->assertNotFound();
    }

    public function test_public_ssr_route_renders_seo_and_open_graph_meta_tags(): void
    {
        $response = $this->get('/m/dar-el-yasmine');
        $response->assertOk();
        $response->assertSee('og:title', false);
        $response->assertSee('name="description"', false);
        $response->assertSee('rel="canonical"', false);

        $this->get('/m/dar-el-yasmine/does-not-exist')->assertNotFound();
    }
}
