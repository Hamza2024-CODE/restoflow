<?php

namespace Tests\Feature\Security;

use App\Enums\MembershipStatus;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Discount;
use App\Models\Menu;
use App\Models\Plan;
use App\Models\Product;
use App\Models\ProductExtra;
use App\Models\ProductImage;
use App\Models\ProductVariation;
use App\Models\Restaurant;
use App\Models\RestaurantMembership;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\FileUploadService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class Phase3MultiTenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    private Restaurant $restA;

    private Restaurant $restB;

    private User $ownerA;

    private User $managerA;

    private User $staffA;

    private User $ownerB;

    private User $staffB;

    private string $tokenOwnerA;

    private string $tokenManagerA;

    private string $tokenOwnerB;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->seed(DatabaseSeeder::class);

        $ownerRole = Role::query()->where('name', 'restaurant_owner')->firstOrFail();
        $managerRole = Role::query()->where('name', 'restaurant_manager')->firstOrFail();
        $waiterRole = Role::query()->where('name', 'waiter')->firstOrFail();

        $this->restA = Restaurant::query()->where('slug', 'dar-el-yasmine')->firstOrFail();
        $this->ownerA = User::query()->where('email', 'owner@elyasmine.local')->firstOrFail();
        $this->staffA = User::query()->where('email', 'kitchen@elyasmine.local')->firstOrFail();

        $this->managerA = User::factory()->create(['email' => 'manager.a@sec.test']);
        RestaurantMembership::create([
            'restaurant_id' => $this->restA->id,
            'user_id' => $this->managerA->id,
            'role_id' => $managerRole->id,
            'status' => MembershipStatus::ACTIVE,
        ]);

        $this->restB = Restaurant::factory()->create(['slug' => 'tenant-bravo']);
        $this->ownerB = User::factory()->create(['email' => 'owner.b@sec.test']);
        $this->staffB = User::factory()->create(['email' => 'staff.b@sec.test']);

        RestaurantMembership::create([
            'restaurant_id' => $this->restB->id,
            'user_id' => $this->ownerB->id,
            'role_id' => $ownerRole->id,
            'status' => MembershipStatus::ACTIVE,
        ]);
        RestaurantMembership::create([
            'restaurant_id' => $this->restB->id,
            'user_id' => $this->staffB->id,
            'role_id' => $waiterRole->id,
            'status' => MembershipStatus::ACTIVE,
        ]);

        $this->tokenOwnerA = $this->postJson('/api/v1/auth/login', [
            'email' => 'owner@elyasmine.local',
            'password' => 'OwnerStrong!2026#',
            'client_app' => 'web',
        ])->assertOk()->json('token');

        $this->app['auth']->forgetGuards();
        $this->tokenManagerA = $this->postJson('/api/v1/auth/login', [
            'email' => 'manager.a@sec.test',
            'password' => 'StrongPass!2026',
            'client_app' => 'web',
        ])->assertOk()->json('token');

        $this->app['auth']->forgetGuards();
        $this->tokenOwnerB = $this->postJson('/api/v1/auth/login', [
            'email' => 'owner.b@sec.test',
            'password' => 'StrongPass!2026',
            'client_app' => 'web',
        ])->assertOk()->json('token');
        $this->app['auth']->forgetGuards();
    }

    public function test_adversarial_idor_and_body_manipulation_between_restaurants_are_blocked(): void
    {
        $menuB = Menu::factory()->create(['restaurant_id' => $this->restB->id]);
        $catB = Category::factory()->create(['restaurant_id' => $this->restB->id, 'menu_id' => $menuB->id]);
        $prodB = Product::factory()->create(['restaurant_id' => $this->restB->id, 'category_id' => $catB->id]);
        $varB = ProductVariation::create([
            'restaurant_id' => $this->restB->id,
            'product_id' => $prodB->id,
            'name' => ['en' => 'Bravo XL'],
            'price_minor' => 250000,
        ]);
        $extraB = ProductExtra::create([
            'restaurant_id' => $this->restB->id,
            'product_id' => $prodB->id,
            'name' => ['en' => 'Bravo Sauce'],
            'price_minor' => 30000,
        ]);
        $imgB = ProductImage::create([
            'restaurant_id' => $this->restB->id,
            'product_id' => $prodB->id,
            'disk' => 'public',
            'path' => "tenants/{$this->restB->id}/products/secret.png",
            'is_primary' => true,
        ]);
        Storage::disk('public')->put($imgB->path, 'fake-png-bytes');

        $discB = Discount::create([
            'restaurant_id' => $this->restB->id,
            'code' => 'BRAVO50',
            'name' => ['en' => 'Bravo Secret 50%'],
            'discount_type' => 'percentage_bps',
            'value' => 5000,
        ]);
        $membershipB = RestaurantMembership::query()->where('restaurant_id', $this->restB->id)->where('user_id', $this->staffB->id)->firstOrFail();
        $ticketB = SupportTicket::create([
            'uuid' => (string) Str::uuid(),
            'restaurant_id' => $this->restB->id,
            'user_id' => $this->ownerB->id,
            'ticket_number' => 'TKT-BRAVO-1',
            'subject' => 'Confidential billing dispute',
            'status' => 'open',
        ]);
        $plan = Plan::query()->where('code', 'basic')->firstOrFail();
        $subB = Subscription::create([
            'uuid' => (string) Str::uuid(),
            'restaurant_id' => $this->restB->id,
            'plan_id' => $plan->id,
            'status' => 'pending',
            'billing_cycle' => 'monthly',
            'activation_method' => 'manual_developer',
        ]);

        // 1. Header swap / token confusion blocked
        $this->withToken($this->tokenOwnerA)
            ->withHeader('X-Restaurant-Id', (string) $this->restB->id)
            ->getJson('/api/v1/restaurant/profile')
            ->assertForbidden();

        // 2. IDOR against Restaurant B's entities using Restaurant A's context
        $headersA = ['X-Restaurant-Id' => (string) $this->restA->id];

        $this->withToken($this->tokenOwnerA)->withHeaders($headersA)->getJson("/api/v1/restaurant/menus/{$menuB->id}")->assertNotFound();
        $this->withToken($this->tokenOwnerA)->withHeaders($headersA)->patchJson("/api/v1/restaurant/categories/{$catB->id}", ['name' => ['en' => 'Tampered']])->assertNotFound();
        $this->withToken($this->tokenOwnerA)->withHeaders($headersA)->deleteJson("/api/v1/restaurant/categories/{$catB->id}")->assertNotFound();
        $this->withToken($this->tokenOwnerA)->withHeaders($headersA)->getJson("/api/v1/restaurant/products/{$prodB->id}")->assertNotFound();
        $this->withToken($this->tokenOwnerA)->withHeaders($headersA)->patchJson("/api/v1/restaurant/products/{$prodB->id}", ['base_price_minor' => 1])->assertNotFound();
        $this->withToken($this->tokenOwnerA)->withHeaders($headersA)->deleteJson("/api/v1/restaurant/products/{$prodB->id}")->assertNotFound();
        $this->withToken($this->tokenOwnerA)->withHeaders($headersA)->patchJson("/api/v1/restaurant/products/{$prodB->id}/variations/{$varB->id}", ['price_minor' => 1])->assertNotFound();
        $this->withToken($this->tokenOwnerA)->withHeaders($headersA)->deleteJson("/api/v1/restaurant/products/{$prodB->id}/variations/{$varB->id}")->assertNotFound();
        $this->withToken($this->tokenOwnerA)->withHeaders($headersA)->patchJson("/api/v1/restaurant/products/{$prodB->id}/extras/{$extraB->id}", ['price_minor' => 1])->assertNotFound();
        $this->withToken($this->tokenOwnerA)->withHeaders($headersA)->deleteJson("/api/v1/restaurant/products/{$prodB->id}/extras/{$extraB->id}")->assertNotFound();
        $this->withToken($this->tokenOwnerA)->withHeaders($headersA)->patchJson("/api/v1/restaurant/products/{$prodB->id}/images/{$imgB->id}/primary")->assertNotFound();
        $this->withToken($this->tokenOwnerA)->withHeaders($headersA)->deleteJson("/api/v1/restaurant/products/{$prodB->id}/images/{$imgB->id}")->assertNotFound();
        $this->withToken($this->tokenOwnerA)->withHeaders($headersA)->patchJson("/api/v1/restaurant/discounts/{$discB->id}", ['value' => 9900])->assertNotFound();
        $this->withToken($this->tokenOwnerA)->withHeaders($headersA)->deleteJson("/api/v1/restaurant/discounts/{$discB->id}")->assertNotFound();
        $this->withToken($this->tokenManagerA)->withHeaders($headersA)->patchJson("/api/v1/restaurant/staff/{$membershipB->id}", ['role_name' => 'restaurant_owner'])->assertNotFound();
        $this->withToken($this->tokenManagerA)->withHeaders($headersA)->deleteJson("/api/v1/restaurant/staff/{$membershipB->id}")->assertNotFound();
        $this->withToken($this->tokenOwnerA)->withHeaders($headersA)->postJson("/api/v1/restaurant/support/tickets/{$ticketB->id}/reply", ['body' => 'Exfiltrate'])->assertNotFound();

        // 3. Body restaurant_id / category_id / menu_id / subscription_id manipulation
        $catCreate = $this->withToken($this->tokenOwnerA)->withHeaders($headersA)->postJson('/api/v1/restaurant/categories', [
            'restaurant_id' => $this->restB->id,
            'menu_id' => $menuB->id,
            'name' => ['en' => 'Injected Menu'],
        ]);
        $catCreate->assertUnprocessable();

        $catValidA = $this->withToken($this->tokenOwnerA)->withHeaders($headersA)->postJson('/api/v1/restaurant/categories', [
            'restaurant_id' => $this->restB->id,
            'name' => ['en' => 'Alpha Category'],
        ])->assertCreated();
        $this->assertSame($this->restA->id, $catValidA->json('data.restaurant_id'));

        $this->withToken($this->tokenOwnerA)->withHeaders($headersA)->postJson('/api/v1/restaurant/products', [
            'restaurant_id' => $this->restB->id,
            'category_id' => $catB->id,
            'name' => ['en' => 'Cross Cat Product'],
            'base_price_minor' => 1000,
        ])->assertUnprocessable();

        $this->withToken($this->tokenOwnerA)->withHeaders($headersA)->postJson('/api/v1/restaurant/subscription/payments', [
            'subscription_id' => $subB->id,
            'amount_minor' => 390000,
            'payment_method' => 'cash',
            'reference_number' => 'TAMPER-123',
        ])->assertUnprocessable();

        // 4. Cross-tenant file upload & file deletion checks
        $this->withToken($this->tokenOwnerA)->withHeaders($headersA)->post("/api/v1/restaurant/products/{$prodB->id}/images", [
            'file' => UploadedFile::fake()->image('hack.png', 100, 100),
        ], ['Accept' => 'application/json'])->assertNotFound();

        app(FileUploadService::class)->deletePublicFile($imgB->path, $this->restA);
        Storage::disk('public')->assertExists($imgB->path);

        // 5. Cross-tenant Audit Log isolation
        AuditLog::create([
            'actor_id' => $this->ownerB->id,
            'actor_type' => 'restaurant_user',
            'restaurant_id' => $this->restB->id,
            'action' => 'bravo.secret_event',
            'created_at' => now(),
        ]);

        $auditRes = $this->withToken($this->tokenOwnerA)->withHeaders($headersA)->getJson('/api/v1/restaurant/audit-logs')->assertOk();
        $actions = collect($auditRes->json('data'))->pluck('action')->all();
        $this->assertNotContains('bravo.secret_event', $actions);

        // Verify Bravo records remained untouched
        $this->assertDatabaseHas('products', ['id' => $prodB->id, 'base_price_minor' => $prodB->base_price_minor]);
        $this->assertDatabaseHas('discounts', ['id' => $discB->id, 'value' => 5000]);
    }
}
