<?php

namespace Tests\Feature\Api\V1;

use App\Enums\MembershipStatus;
use App\Models\Category;
use App\Models\Discount;
use App\Models\Plan;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\RestaurantMembership;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\SupportTicket;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class RestaurantManagementTest extends TestCase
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
        $this->ownerB = User::factory()->create(['email' => 'owner.b@isolated.test']);
        $this->restB = Restaurant::factory()->create(['slug' => 'isolated-b']);
        RestaurantMembership::create([
            'restaurant_id' => $this->restB->id,
            'user_id' => $this->ownerB->id,
            'role_id' => $ownerRole->id,
            'status' => MembershipStatus::ACTIVE,
        ]);

        $this->app['auth']->forgetGuards();
        $loginB = $this->postJson('/api/v1/auth/login', [
            'email' => 'owner.b@isolated.test',
            'password' => 'StrongPass!2026',
            'client_app' => 'web',
        ])->assertOk();
        $this->tokenB = $loginB->json('token');
        $this->app['auth']->forgetGuards();
    }

    public function test_dashboard_profile_settings_and_secure_image_upload(): void
    {
        $this->withToken($this->tokenA)
            ->withHeader('X-Restaurant-Id', (string) $this->restA->id)
            ->getJson('/api/v1/restaurant/dashboard')
            ->assertOk()
            ->assertJsonStructure(['kpis' => ['products', 'categories', 'staff'], 'quotas' => ['limits', 'usage']]);

        $this->withToken($this->tokenA)
            ->withHeader('X-Restaurant-Id', (string) $this->restA->id)
            ->patchJson('/api/v1/restaurant/profile', [
                'city' => 'Constantine',
                'commercial_register_number' => 'RC-25-991100',
            ])->assertOk()
            ->assertJsonPath('data.city', 'Constantine');

        $this->withToken($this->tokenA)
            ->withHeader('X-Restaurant-Id', (string) $this->restA->id)
            ->patchJson('/api/v1/restaurant/settings', [
                'tax_rate_bps' => 900,
                'printer_paper_width_mm' => 58,
            ])->assertOk()
            ->assertJsonPath('data.printer_paper_width_mm', 58);

        // Genuine PNG upload succeeds
        $validImage = UploadedFile::fake()->image('logo.png', 200, 200);
        $uploadRes = $this->withToken($this->tokenA)
            ->withHeader('X-Restaurant-Id', (string) $this->restA->id)
            ->post('/api/v1/restaurant/profile/media', [
                'type' => 'logo',
                'file' => $validImage,
            ], ['Accept' => 'application/json']);

        $uploadRes->assertOk();
        Storage::disk('public')->assertExists($uploadRes->json('data.logo_path'));

        // Disguised PHP payload claiming to be .jpg MUST be blocked & logged
        $maliciousFile = UploadedFile::fake()->createWithContent('shell.jpg', '<?php system($_GET["cmd"]); ?>', 'image/jpeg');
        $this->withToken($this->tokenA)
            ->withHeader('X-Restaurant-Id', (string) $this->restA->id)
            ->post('/api/v1/restaurant/profile/media', [
                'type' => 'logo',
                'file' => $maliciousFile,
            ], ['Accept' => 'application/json'])
            ->assertUnprocessable();

        $this->assertDatabaseHas('security_events', [
            'event_type' => 'invalid_upload_blocked',
            'restaurant_id' => $this->restA->id,
        ]);
    }

    public function test_staff_management_enforces_quotas_and_rejects_platform_roles(): void
    {
        // Reject platform_owner role on tenant staff endpoint
        $this->withToken($this->tokenA)
            ->withHeader('X-Restaurant-Id', (string) $this->restA->id)
            ->postJson('/api/v1/restaurant/staff', [
                'name' => 'Fake Admin',
                'email' => 'fake@elyasmine.local',
                'password' => 'PassStrong123',
                'role_name' => 'platform_owner',
            ])->assertUnprocessable();

        // Add cashier cleanly
        $addRes = $this->withToken($this->tokenA)
            ->withHeader('X-Restaurant-Id', (string) $this->restA->id)
            ->postJson('/api/v1/restaurant/staff', [
                'name' => 'Nadia Cashier',
                'email' => 'cashier@elyasmine.local',
                'password' => 'CashierStrong123',
                'role_name' => 'cashier',
            ]);

        $addRes->assertCreated()
            ->assertJsonPath('data.role.name', 'cashier');

        // Enforce max_staff quota on Rest B (trial plan max_staff = 3; currently 1)
        $trialPlan = Plan::query()->where('code', 'free_trial')->firstOrFail();
        Subscription::create([
            'uuid' => (string) Str::uuid(),
            'restaurant_id' => $this->restB->id,
            'plan_id' => $trialPlan->id,
            'status' => 'active',
            'billing_cycle' => 'trial',
            'activation_method' => 'trial',
            'plan_snapshot' => ['max_staff' => 2, 'max_products' => 1],
        ]);

        $this->app['auth']->forgetGuards();
        $this->withToken($this->tokenB)
            ->withHeader('X-Restaurant-Id', (string) $this->restB->id)
            ->postJson('/api/v1/restaurant/staff', [
                'name' => 'Staff Two',
                'email' => 'staff2@isolated.test',
                'password' => 'StaffStrong123',
                'role_name' => 'waiter',
            ])->assertCreated();

        // 3rd staff exceeds max_staff = 2
        $this->withToken($this->tokenB)
            ->withHeader('X-Restaurant-Id', (string) $this->restB->id)
            ->postJson('/api/v1/restaurant/staff', [
                'name' => 'Staff Three',
                'email' => 'staff3@isolated.test',
                'password' => 'StaffStrong123',
                'role_name' => 'waiter',
            ])->assertUnprocessable();
    }

    public function test_catalog_discounts_and_cross_tenant_isolation_across_phase3_entities(): void
    {
        // Create Category, Product, Variation, Extra, Image, Discount, Ticket on Rest A
        $catRes = $this->withToken($this->tokenA)
            ->withHeader('X-Restaurant-Id', (string) $this->restA->id)
            ->postJson('/api/v1/restaurant/categories', [
                'name' => ['en' => 'Desserts', 'fr' => 'Desserts', 'ar' => 'الحلويات'],
            ])->assertCreated();

        $catId = $catRes->json('data.id');

        $prodRes = $this->withToken($this->tokenA)
            ->withHeader('X-Restaurant-Id', (string) $this->restA->id)
            ->postJson('/api/v1/restaurant/products', [
                'category_id' => $catId,
                'name' => ['en' => 'Pistachio Baklava', 'ar' => 'بقلاوة بالفستق'],
                'base_price_minor' => 65000,
                'prep_time_minutes' => 5,
            ])->assertCreated();

        $prodId = $prodRes->json('data.id');

        $this->withToken($this->tokenA)
            ->withHeader('X-Restaurant-Id', (string) $this->restA->id)
            ->patchJson("/api/v1/restaurant/products/{$prodId}/availability", ['is_available' => false])
            ->assertOk()
            ->assertJsonPath('data.is_available', false);

        $this->withToken($this->tokenA)
            ->withHeader('X-Restaurant-Id', (string) $this->restA->id)
            ->postJson("/api/v1/restaurant/products/{$prodId}/variations", [
                'name' => ['en' => 'Box of 6'],
                'price_minor' => 180000,
            ])->assertCreated();

        $this->withToken($this->tokenA)
            ->withHeader('X-Restaurant-Id', (string) $this->restA->id)
            ->postJson("/api/v1/restaurant/products/{$prodId}/extras", [
                'name' => ['en' => 'Extra Pistachio'],
                'price_minor' => 25000,
            ])->assertCreated();

        $discRes = $this->withToken($this->tokenA)
            ->withHeader('X-Restaurant-Id', (string) $this->restA->id)
            ->postJson('/api/v1/restaurant/discounts', [
                'code' => 'WELCOME10',
                'name' => ['en' => 'Welcome 10%'],
                'discount_type' => 'percentage_bps',
                'value' => 1000,
            ])->assertCreated();
        $discId = $discRes->json('data.id');

        $ticketA = SupportTicket::query()->where('restaurant_id', $this->restA->id)->firstOrFail();
        $membershipA = RestaurantMembership::query()->where('restaurant_id', $this->restA->id)->firstOrFail();

        // Now verify Restaurant B CANNOT access or mutate ANY of Restaurant A's resources!
        $this->app['auth']->forgetGuards();

        $this->withToken($this->tokenB)
            ->withHeader('X-Restaurant-Id', (string) $this->restB->id)
            ->patchJson("/api/v1/restaurant/categories/{$catId}", ['name' => ['en' => 'Hacked']])
            ->assertNotFound();

        $this->withToken($this->tokenB)
            ->withHeader('X-Restaurant-Id', (string) $this->restB->id)
            ->getJson("/api/v1/restaurant/products/{$prodId}")
            ->assertNotFound();

        $this->withToken($this->tokenB)
            ->withHeader('X-Restaurant-Id', (string) $this->restB->id)
            ->deleteJson("/api/v1/restaurant/discounts/{$discId}")
            ->assertNotFound();

        $this->withToken($this->tokenB)
            ->withHeader('X-Restaurant-Id', (string) $this->restB->id)
            ->patchJson("/api/v1/restaurant/staff/{$membershipA->id}", ['status' => 'suspended'])
            ->assertNotFound();

        $this->withToken($this->tokenB)
            ->withHeader('X-Restaurant-Id', (string) $this->restB->id)
            ->postJson("/api/v1/restaurant/support/tickets/{$ticketA->id}/reply", ['body' => 'Cross tenant snooping'])
            ->assertNotFound();

        // Product referencing Rest A's category from Rest B must also fail
        $this->withToken($this->tokenB)
            ->withHeader('X-Restaurant-Id', (string) $this->restB->id)
            ->postJson('/api/v1/restaurant/products', [
                'category_id' => $catId,
                'name' => ['en' => 'Sneaky Item'],
                'base_price_minor' => 5000,
            ])->assertUnprocessable();
    }
}
