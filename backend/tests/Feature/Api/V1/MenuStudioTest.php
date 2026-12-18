<?php

namespace Tests\Feature\Api\V1;

use App\Enums\MembershipStatus;
use App\Models\Category;
use App\Models\Menu;
use App\Models\MenuTheme;
use App\Models\MenuVersion;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\RestaurantMembership;
use App\Models\Role;
use App\Models\SecurityEvent;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MenuStudioTest extends TestCase
{
    use RefreshDatabase;

    private User $ownerA;

    private Restaurant $restA;

    private string $tokenA;

    private User $ownerB;

    private Restaurant $restB;

    private string $tokenB;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->seed(DatabaseSeeder::class);

        $this->ownerA = User::query()->where('email', 'owner@elyasmine.local')->firstOrFail();
        $this->restA = Restaurant::query()->where('slug', 'dar-el-yasmine')->firstOrFail();

        $loginA = $this->postJson('/api/v1/auth/login', [
            'email' => 'owner@elyasmine.local',
            'password' => 'OwnerStrong!2026#',
            'client_app' => 'web',
        ])->assertOk();
        $this->tokenA = $loginA->json('token');

        $ownerRole = Role::query()->where('name', 'restaurant_owner')->firstOrFail();
        $this->ownerB = User::factory()->create(['email' => 'owner.b@menu.test']);
        $this->restB = Restaurant::factory()->create(['slug' => 'menu-isolated-b']);
        RestaurantMembership::create([
            'restaurant_id' => $this->restB->id,
            'user_id' => $this->ownerB->id,
            'role_id' => $ownerRole->id,
            'status' => MembershipStatus::ACTIVE,
        ]);

        $this->app['auth']->forgetGuards();
        $loginB = $this->postJson('/api/v1/auth/login', [
            'email' => 'owner.b@menu.test',
            'password' => 'StrongPass!2026',
            'client_app' => 'web',
        ])->assertOk();
        $this->tokenB = $loginB->json('token');
        $this->app['auth']->forgetGuards();
    }

    public function test_menu_crud_slug_collision_duplication_and_banner_upload(): void
    {
        $standardTheme = MenuTheme::query()->where('code', 'atelier_editorial')->firstOrFail();

        $first = $this->withToken($this->tokenA)
            ->withHeader('X-Restaurant-Id', (string) $this->restA->id)
            ->postJson('/api/v1/restaurant/menus', [
                'name' => ['en' => 'Weekend Brunch', 'fr' => 'Brunch Weekend', 'ar' => 'فطور نهاية الأسبوع'],
                'theme_id' => $standardTheme->id,
                'display_mode' => 'standard',
                'default_locale' => 'en',
            ])
            ->assertCreated()
            ->assertJsonPath('data.slug', 'weekend-brunch');

        $second = $this->withToken($this->tokenA)
            ->withHeader('X-Restaurant-Id', (string) $this->restA->id)
            ->postJson('/api/v1/restaurant/menus', [
                'name' => ['en' => 'Weekend Brunch'],
                'theme_id' => $standardTheme->id,
            ])
            ->assertCreated()
            ->assertJsonPath('data.slug', 'weekend-brunch-1');

        $menuId = $first->json('data.id');

        $bannerUpload = $this->withToken($this->tokenA)
            ->withHeader('X-Restaurant-Id', (string) $this->restA->id)
            ->post('/api/v1/restaurant/menus/'.$menuId.'/banner', [
                'file' => UploadedFile::fake()->image('hero.png', 1200, 500),
            ], ['Accept' => 'application/json'])
            ->assertOk();

        $bannerPath = $bannerUpload->json('data.draft_config.branding.banner_image_path');
        $this->assertNotEmpty($bannerPath);
        Storage::disk('public')->assertExists($bannerPath);

        $copy = $this->withToken($this->tokenA)
            ->withHeader('X-Restaurant-Id', (string) $this->restA->id)
            ->postJson('/api/v1/restaurant/menus/'.$menuId.'/duplicate')
            ->assertCreated()
            ->assertJsonPath('data.status', 'draft');

        $this->withToken($this->tokenA)
            ->withHeader('X-Restaurant-Id', (string) $this->restA->id)
            ->postJson('/api/v1/restaurant/menus/'.$copy->json('data.id').'/archive')
            ->assertOk()
            ->assertJsonPath('data.status', 'archived');

        $this->withToken($this->tokenA)
            ->withHeader('X-Restaurant-Id', (string) $this->restA->id)
            ->deleteJson('/api/v1/restaurant/menus/'.$second->json('data.id'))
            ->assertOk();
    }

    public function test_draft_validation_rejects_xss_dangerous_keys_and_invalid_hex_colors(): void
    {
        $menu = Menu::withoutGlobalScopes()->where('restaurant_id', $this->restA->id)->firstOrFail();
        $baseConfig = $menu->draft_config;

        $xssConfig = $baseConfig;
        $xssConfig['custom_js'] = 'alert(document.cookie)';
        $this->withToken($this->tokenA)
            ->withHeader('X-Restaurant-Id', (string) $this->restA->id)
            ->patchJson('/api/v1/restaurant/menus/'.$menu->id.'/draft', [
                'draft_config' => $xssConfig,
            ])
            ->assertStatus(422);

        $scriptConfig = $baseConfig;
        $scriptConfig['branding']['banner_title'] = ['en' => '<script>alert(1)</script>Hello'];
        $this->withToken($this->tokenA)
            ->withHeader('X-Restaurant-Id', (string) $this->restA->id)
            ->patchJson('/api/v1/restaurant/menus/'.$menu->id.'/draft', [
                'draft_config' => $scriptConfig,
            ])
            ->assertStatus(422);

        $badHex = $baseConfig;
        $badHex['palette']['primary'] = 'not-a-hex';
        $this->withToken($this->tokenA)
            ->withHeader('X-Restaurant-Id', (string) $this->restA->id)
            ->patchJson('/api/v1/restaurant/menus/'.$menu->id.'/draft', [
                'draft_config' => $badHex,
            ])
            ->assertStatus(422);
    }

    public function test_menu_specific_catalog_ordering_and_visibility_does_not_mutate_global_catalog(): void
    {
        $menu = Menu::withoutGlobalScopes()->where('restaurant_id', $this->restA->id)->firstOrFail();

        $workspace = $this->withToken($this->tokenA)
            ->withHeader('X-Restaurant-Id', (string) $this->restA->id)
            ->getJson('/api/v1/restaurant/menus/'.$menu->id)
            ->assertOk()
            ->json();

        $categories = $workspace['menu_categories'];
        $products = $workspace['menu_products'];
        $this->assertGreaterThanOrEqual(2, count($categories));
        $this->assertGreaterThanOrEqual(2, count($products));

        $globalCatBefore = Category::withoutGlobalScopes()->where('restaurant_id', $this->restA->id)->pluck('sort_order', 'id')->all();
        $globalProdBefore = Product::withoutGlobalScopes()->where('restaurant_id', $this->restA->id)->pluck('is_available', 'id')->all();

        $reorderedCats = [
            ['category_id' => $categories[1]['category_id'], 'sort_order' => 1, 'is_visible' => true],
            ['category_id' => $categories[0]['category_id'], 'sort_order' => 2, 'is_visible' => false],
        ];
        $reorderedProds = [
            ['product_id' => $products[1]['product_id'], 'sort_order' => 1, 'is_visible' => true, 'is_featured' => true],
            ['product_id' => $products[0]['product_id'], 'sort_order' => 2, 'is_visible' => false, 'is_featured' => false],
        ];

        $this->withToken($this->tokenA)
            ->withHeader('X-Restaurant-Id', (string) $this->restA->id)
            ->patchJson('/api/v1/restaurant/menus/'.$menu->id.'/catalog-order', [
                'categories' => $reorderedCats,
                'products' => $reorderedProds,
            ])
            ->assertOk()
            ->assertJsonPath('menu_categories.0.category_id', $categories[1]['category_id'])
            ->assertJsonPath('menu_products.0.product_id', $products[1]['product_id']);

        $globalCatAfter = Category::withoutGlobalScopes()->where('restaurant_id', $this->restA->id)->pluck('sort_order', 'id')->all();
        $globalProdAfter = Product::withoutGlobalScopes()->where('restaurant_id', $this->restA->id)->pluck('is_available', 'id')->all();

        $this->assertSame($globalCatBefore, $globalCatAfter);
        $this->assertSame($globalProdBefore, $globalProdAfter);
        $this->assertTrue((bool) Category::withoutGlobalScopes()->find($categories[0]['category_id'])->is_active);
    }

    public function test_publish_unpublish_and_version_history_restore_lifecycle(): void
    {
        $menu = Menu::withoutGlobalScopes()->where('restaurant_id', $this->restA->id)->firstOrFail();
        $v2Config = $menu->draft_config;
        $v2Config['palette']['primary'] = '#10B981';

        $this->withToken($this->tokenA)
            ->withHeader('X-Restaurant-Id', (string) $this->restA->id)
            ->patchJson('/api/v1/restaurant/menus/'.$menu->id.'/draft', [
                'draft_config' => $v2Config,
                'change_summary' => 'Emerald palette update',
            ])
            ->assertOk();

        $pubRes = $this->withToken($this->tokenA)
            ->withHeader('X-Restaurant-Id', (string) $this->restA->id)
            ->postJson('/api/v1/restaurant/menus/'.$menu->id.'/publish', [
                'change_summary' => 'Release emerald theme',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'published')
            ->assertJsonPath('data.published_config.palette.primary', '#10B981');

        $emeraldVersion = collect($pubRes->json('data.versions'))->firstWhere('change_summary', 'Release emerald theme');
        $this->assertNotNull($emeraldVersion);

        $v3Config = $v2Config;
        $v3Config['palette']['primary'] = '#EF4444';
        $this->withToken($this->tokenA)
            ->withHeader('X-Restaurant-Id', (string) $this->restA->id)
            ->patchJson('/api/v1/restaurant/menus/'.$menu->id.'/draft', [
                'draft_config' => $v3Config,
                'change_summary' => 'Red experiment',
            ])
            ->assertOk()
            ->assertJsonPath('data.draft_config.palette.primary', '#EF4444');

        // Published live config remains #10B981 until re-published
        $this->assertSame('#10B981', $menu->fresh()->published_config['palette']['primary']);

        $this->withToken($this->tokenA)
            ->withHeader('X-Restaurant-Id', (string) $this->restA->id)
            ->postJson('/api/v1/restaurant/menus/'.$menu->id.'/versions/'.$emeraldVersion['id'].'/restore')
            ->assertOk()
            ->assertJsonPath('data.draft_config.palette.primary', '#10B981');

        $this->withToken($this->tokenA)
            ->withHeader('X-Restaurant-Id', (string) $this->restA->id)
            ->postJson('/api/v1/restaurant/menus/'.$menu->id.'/unpublish')
            ->assertOk()
            ->assertJsonPath('data.status', 'draft');

        $this->assertDatabaseHas('audit_logs', ['restaurant_id' => $this->restA->id, 'action' => 'menu.published']);
        $this->assertDatabaseHas('audit_logs', ['restaurant_id' => $this->restA->id, 'action' => 'menu.version_restored']);
    }

    public function test_plan_quotas_enforce_max_menus_and_pro_themes(): void
    {
        $standardTheme = MenuTheme::query()->where('code', 'atelier_editorial')->firstOrFail();
        $proTheme = MenuTheme::query()->where('code', 'bistro_noir')->firstOrFail();

        // restB falls back to free_trial (max_menus = 1, menu_studio_pro = false)
        $this->withToken($this->tokenB)
            ->withHeader('X-Restaurant-Id', (string) $this->restB->id)
            ->postJson('/api/v1/restaurant/menus', [
                'name' => ['en' => 'Pro Attempt'],
                'theme_id' => $proTheme->id,
            ])
            ->assertStatus(422);

        $this->withToken($this->tokenB)
            ->withHeader('X-Restaurant-Id', (string) $this->restB->id)
            ->postJson('/api/v1/restaurant/menus', [
                'name' => ['en' => 'First Standard Menu'],
                'theme_id' => $standardTheme->id,
            ])
            ->assertCreated();

        $this->withToken($this->tokenB)
            ->withHeader('X-Restaurant-Id', (string) $this->restB->id)
            ->postJson('/api/v1/restaurant/menus', [
                'name' => ['en' => 'Second Exceeding Quota'],
                'theme_id' => $standardTheme->id,
            ])
            ->assertStatus(422);
    }

    public function test_multi_tenant_isolation_and_rbac_blocks_cross_tenant_menu_and_version_access(): void
    {
        $menuA = Menu::withoutGlobalScopes()->where('restaurant_id', $this->restA->id)->firstOrFail();
        $versionA = MenuVersion::withoutGlobalScopes()->where('menu_id', $menuA->id)->firstOrFail();

        // RestB cannot switch X-Restaurant-Id header to RestA (triggers security event)
        $this->withToken($this->tokenB)
            ->withHeader('X-Restaurant-Id', (string) $this->restA->id)
            ->getJson('/api/v1/restaurant/menus')
            ->assertForbidden();

        // Cross-tenant attempts by ownerB must be rejected (404 via tenant-scoped binding)
        $this->withToken($this->tokenB)
            ->withHeader('X-Restaurant-Id', (string) $this->restB->id)
            ->getJson('/api/v1/restaurant/menus/'.$menuA->id)
            ->assertNotFound();

        $this->withToken($this->tokenB)
            ->withHeader('X-Restaurant-Id', (string) $this->restB->id)
            ->postJson('/api/v1/restaurant/menus/'.$menuA->id.'/publish')
            ->assertNotFound();

        $this->withToken($this->tokenB)
            ->withHeader('X-Restaurant-Id', (string) $this->restB->id)
            ->deleteJson('/api/v1/restaurant/menus/'.$menuA->id)
            ->assertNotFound();

        $menuB = $this->withToken($this->tokenB)
            ->withHeader('X-Restaurant-Id', (string) $this->restB->id)
            ->postJson('/api/v1/restaurant/menus', [
                'name' => ['en' => 'RestB Menu'],
            ])
            ->assertCreated()
            ->json('data');

        // RestB cannot restore a version belonging to RestA
        $this->withToken($this->tokenB)
            ->withHeader('X-Restaurant-Id', (string) $this->restB->id)
            ->postJson('/api/v1/restaurant/menus/'.$menuB['id'].'/versions/'.$versionA->id.'/restore')
            ->assertNotFound();

        // RestA cannot restore menuA2's version into menuA even within the same tenant
        $this->app['auth']->forgetGuards();
        $menuA2 = $this->withToken($this->tokenA)
            ->withHeader('X-Restaurant-Id', (string) $this->restA->id)
            ->postJson('/api/v1/restaurant/menus', ['name' => ['en' => 'Drinks Only']])
            ->assertCreated()
            ->json('data');
        $versionA2 = MenuVersion::withoutGlobalScopes()->where('menu_id', $menuA2['id'])->firstOrFail();

        $this->withToken($this->tokenA)
            ->withHeader('X-Restaurant-Id', (string) $this->restA->id)
            ->postJson('/api/v1/restaurant/menus/'.$menuA->id.'/versions/'.$versionA2->id.'/restore')
            ->assertNotFound();

        // RestB cannot inject RestA's category ID into RestB's catalog order
        $this->app['auth']->forgetGuards();
        $catA = Category::withoutGlobalScopes()->where('restaurant_id', $this->restA->id)->firstOrFail();
        $this->withToken($this->tokenB)
            ->withHeader('X-Restaurant-Id', (string) $this->restB->id)
            ->patchJson('/api/v1/restaurant/menus/'.$menuB['id'].'/catalog-order', [
                'categories' => [['category_id' => $catA->id, 'sort_order' => 1, 'is_visible' => true]],
            ])
            ->assertStatus(422);

        // Kitchen staff without menu.studio.edit or menu.publish cannot mutate menus
        $kitchenRole = Role::query()->where('name', 'kitchen_staff')->firstOrFail();
        $chef = User::factory()->create(['email' => 'chef.menu@isolated.test']);
        RestaurantMembership::create([
            'restaurant_id' => $this->restA->id,
            'user_id' => $chef->id,
            'role_id' => $kitchenRole->id,
            'status' => MembershipStatus::ACTIVE,
        ]);

        $this->app['auth']->forgetGuards();
        $chefToken = $this->postJson('/api/v1/auth/login', [
            'email' => 'chef.menu@isolated.test',
            'password' => 'StrongPass!2026',
            'client_app' => 'web',
        ])->assertOk()->json('token');
        $this->app['auth']->forgetGuards();

        $this->withToken($chefToken)
            ->withHeader('X-Restaurant-Id', (string) $this->restA->id)
            ->postJson('/api/v1/restaurant/menus/'.$menuA->id.'/publish')
            ->assertForbidden();

        $this->assertTrue(
            SecurityEvent::query()->where('event_type', 'cross_tenant_blocked')->exists()
        );
    }
}
