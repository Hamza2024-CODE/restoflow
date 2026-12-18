<?php

namespace Tests\Feature\Api\V1;

use App\Enums\MembershipStatus;
use App\Enums\RestaurantStatus;
use App\Models\Menu;
use App\Models\Restaurant;
use App\Models\RestaurantMembership;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PlanSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenantIsolationAndRbacTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolesAndPermissionsSeeder::class, PlanSeeder::class]);
    }

    public function test_restaurant_registration_creates_isolated_tenant_and_blocks_operational_writes_until_approved(): void
    {
        $res = $this->postJson('/api/v1/auth/register-restaurant', [
            'owner_name' => 'Amine Khelifi',
            'owner_email' => 'amine@casbahgrill.test',
            'owner_phone' => '+213551234567',
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
            'restaurant_name' => 'Casbah Grill',
            'city' => 'Algiers',
            'plan_code' => 'free_trial',
        ]);

        $res->assertCreated()
            ->assertJsonPath('restaurant.status', RestaurantStatus::PENDING_APPROVAL->value)
            ->assertJsonPath('subscription.plan_code', 'free_trial');

        $token = $res->json('token');
        $restaurantId = $res->json('restaurant.id');

        // Can view own context
        $this->withToken($token)
            ->withHeader('X-Restaurant-Id', (string) $restaurantId)
            ->getJson('/api/v1/restaurant/context')
            ->assertOk()
            ->assertJsonPath('role', 'restaurant_owner');

        // Cannot create operational menus while pending_approval
        $this->withToken($token)
            ->withHeader('X-Restaurant-Id', (string) $restaurantId)
            ->postJson('/api/v1/restaurant/menus', [
                'name' => ['en' => 'Dinner Menu'],
            ])
            ->assertForbidden();

        // Approve restaurant -> operational writes succeed
        Restaurant::query()->where('id', $restaurantId)->update([
            'status' => RestaurantStatus::ACTIVE->value,
            'approved_at' => now(),
        ]);

        $this->withToken($token)
            ->withHeader('X-Restaurant-Id', (string) $restaurantId)
            ->postJson('/api/v1/restaurant/menus', [
                'name' => ['en' => 'Dinner Menu', 'fr' => 'Menu Diner', 'ar' => 'قائمة العشاء'],
            ])
            ->assertCreated();
    }

    public function test_cross_tenant_access_and_token_confusion_are_strictly_blocked(): void
    {
        $ownerRole = Role::query()->where('name', 'restaurant_owner')->firstOrFail();

        $userA = User::factory()->create(['email' => 'owner.a@test.local']);
        $userB = User::factory()->create(['email' => 'owner.b@test.local']);

        $restA = Restaurant::create([
            'slug' => 'alpha-bistro',
            'name' => 'Alpha Bistro',
            'email' => 'alpha@test.local',
            'phone' => '+213550000010',
            'status' => RestaurantStatus::ACTIVE,
        ]);

        $restB = Restaurant::create([
            'slug' => 'beta-cafe',
            'name' => 'Beta Cafe',
            'email' => 'beta@test.local',
            'phone' => '+213550000020',
            'status' => RestaurantStatus::ACTIVE,
        ]);

        RestaurantMembership::create([
            'restaurant_id' => $restA->id,
            'user_id' => $userA->id,
            'role_id' => $ownerRole->id,
            'status' => MembershipStatus::ACTIVE,
        ]);

        // Give userA membership in restB too, so we can specifically prove token tenant pinning blocks cross-tenant token confusion!
        RestaurantMembership::create([
            'restaurant_id' => $restB->id,
            'user_id' => $userB->id,
            'role_id' => $ownerRole->id,
            'status' => MembershipStatus::ACTIVE,
        ]);

        $menuB = Menu::create([
            'restaurant_id' => $restB->id,
            'name' => ['en' => 'Beta Secret Menu'],
            'slug' => 'beta-secret',
            'is_active' => true,
        ]);

        $loginA = $this->postJson('/api/v1/auth/login', [
            'email' => 'owner.a@test.local',
            'password' => 'StrongPass!2026',
            'client_app' => 'web',
        ])->assertOk();

        $tokenA = $loginA->json('token');

        // 1. User A attempting to switch X-Restaurant-Id to Restaurant B is blocked
        $this->withToken($tokenA)
            ->withHeader('X-Restaurant-Id', (string) $restB->id)
            ->getJson('/api/v1/restaurant/context')
            ->assertForbidden();

        // 2. User A attempting to read Restaurant B's menu ID directly under their own context gets 404 (isolated by TenantIsolationScope)
        $this->withToken($tokenA)
            ->withHeader('X-Restaurant-Id', (string) $restA->id)
            ->getJson("/api/v1/restaurant/menus/{$menuB->id}")
            ->assertNotFound();

        $this->assertDatabaseHas('security_events', [
            'event_type' => 'cross_tenant_blocked',
            'user_id' => $userA->id,
            'restaurant_id' => $restB->id,
        ]);
    }

    public function test_kitchen_staff_cannot_login_to_manager_app_or_access_menu_management(): void
    {
        $kitchenRole = Role::query()->where('name', 'kitchen_staff')->firstOrFail();

        $chef = User::factory()->create(['email' => 'chef@alpha.local']);
        $rest = Restaurant::create([
            'slug' => 'alpha-kitchen',
            'name' => 'Alpha Kitchen',
            'email' => 'kitchen@alpha.local',
            'phone' => '+213550000030',
            'status' => RestaurantStatus::ACTIVE,
        ]);

        RestaurantMembership::create([
            'restaurant_id' => $rest->id,
            'user_id' => $chef->id,
            'role_id' => $kitchenRole->id,
            'status' => MembershipStatus::ACTIVE,
        ]);

        // Blocked from Manager Android App
        $this->postJson('/api/v1/auth/login', [
            'email' => 'chef@alpha.local',
            'password' => 'StrongPass!2026',
            'client_app' => 'manager_android',
        ])->assertUnprocessable();

        // Allowed into Kitchen Display Android App
        $login = $this->postJson('/api/v1/auth/login', [
            'email' => 'chef@alpha.local',
            'password' => 'StrongPass!2026',
            'client_app' => 'kitchen_android',
            'device_name' => 'Kitchen Tablet 1',
        ])->assertOk();

        $token = $login->json('token');

        // Kitchen staff cannot call menu management endpoint
        $this->withToken($token)
            ->withHeader('X-Restaurant-Id', (string) $rest->id)
            ->getJson('/api/v1/restaurant/menus')
            ->assertForbidden();

        // Logout revokes token cleanly
        $this->withToken($token)
            ->postJson('/api/v1/auth/logout')
            ->assertOk();

        $this->app['auth']->forgetGuards();

        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized();
    }
}
