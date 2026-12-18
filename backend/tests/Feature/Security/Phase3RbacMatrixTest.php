<?php

namespace Tests\Feature\Security;

use App\Enums\MembershipStatus;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Restaurant;
use App\Models\RestaurantMembership;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase3RbacMatrixTest extends TestCase
{
    use RefreshDatabase;

    private Restaurant $restaurant;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->restaurant = Restaurant::query()->where('slug', 'dar-el-yasmine')->firstOrFail();
        $this->category = Category::withoutGlobalScopes()->where('restaurant_id', $this->restaurant->id)->firstOrFail();
    }

    private function createMemberToken(string $roleName, ?array $customPermissions = null, MembershipStatus $status = MembershipStatus::ACTIVE): string
    {
        $role = Role::query()->where('name', $roleName)->firstOrFail();
        $user = User::factory()->create();
        RestaurantMembership::create([
            'restaurant_id' => $this->restaurant->id,
            'user_id' => $user->id,
            'role_id' => $role->id,
            'status' => $status,
            'custom_permissions' => $customPermissions,
        ]);

        return $user->createToken('rbac-test', ["tenant:{$this->restaurant->id}"])->plainTextToken;
    }

    public function test_unauthenticated_and_suspended_and_platform_developer_access(): void
    {
        // Unauthenticated -> 401
        $this->getJson('/api/v1/restaurant/dashboard')->assertUnauthorized();
        $this->getJson('/api/v1/restaurant/products')->assertUnauthorized();

        // Platform developer blocked from tenant routes -> 403
        $dev = User::query()->where('email', 'developer@restaurantos.local')->firstOrFail();
        $devToken = $dev->createToken('dev-test', ['platform:access'])->plainTextToken;
        $this->withToken($devToken)
            ->withHeader('X-Restaurant-Id', (string) $this->restaurant->id)
            ->getJson('/api/v1/restaurant/dashboard')
            ->assertForbidden();

        // Suspended membership blocked -> 403
        $this->app['auth']->forgetGuards();
        $suspendedToken = $this->createMemberToken('restaurant_manager', null, MembershipStatus::SUSPENDED);
        $this->withToken($suspendedToken)
            ->withHeader('X-Restaurant-Id', (string) $this->restaurant->id)
            ->getJson('/api/v1/restaurant/dashboard')
            ->assertForbidden();
    }

    public function test_rbac_matrix_across_owner_manager_menu_editor_cashier_kitchen_and_readonly(): void
    {
        $headers = ['X-Restaurant-Id' => (string) $this->restaurant->id];

        // 1. Restaurant Owner: allowed across operational + billing + audit
        $owner = User::query()->where('email', 'owner@elyasmine.local')->firstOrFail();
        $ownerToken = $owner->createToken('owner', ["tenant:{$this->restaurant->id}"])->plainTextToken;
        $this->withToken($ownerToken)->withHeaders($headers)->getJson('/api/v1/restaurant/dashboard')->assertOk();
        $this->withToken($ownerToken)->withHeaders($headers)->getJson('/api/v1/restaurant/subscription')->assertOk();
        $this->withToken($ownerToken)->withHeaders($headers)->getJson('/api/v1/restaurant/audit-logs')->assertOk();

        // 2. Restaurant Manager: allowed catalog/staff/discounts/settings/audit, FORBIDDEN billing payment submission
        $this->app['auth']->forgetGuards();
        $managerToken = $this->createMemberToken('restaurant_manager');
        $this->withToken($managerToken)->withHeaders($headers)->getJson('/api/v1/restaurant/staff')->assertOk();
        $this->withToken($managerToken)->withHeaders($headers)->getJson('/api/v1/restaurant/discounts')->assertOk();
        $this->withToken($managerToken)->withHeaders($headers)->getJson('/api/v1/restaurant/audit-logs')->assertOk();
        $this->withToken($managerToken)->withHeaders($headers)->postJson('/api/v1/restaurant/subscription/payments', [
            'subscription_id' => 1,
            'amount_minor' => 1000,
            'payment_method' => 'cash',
            'reference_number' => 'MGR-FAIL',
        ])->assertForbidden();

        // 3. Menu Editor: allowed catalog/menus, FORBIDDEN staff/discounts/settings/audit
        $this->app['auth']->forgetGuards();
        $editorToken = $this->createMemberToken('menu_editor');
        $this->withToken($editorToken)->withHeaders($headers)->getJson('/api/v1/restaurant/categories')->assertOk();
        $this->withToken($editorToken)->withHeaders($headers)->getJson('/api/v1/restaurant/menus')->assertOk();
        $this->withToken($editorToken)->withHeaders($headers)->getJson('/api/v1/restaurant/staff')->assertForbidden();
        $this->withToken($editorToken)->withHeaders($headers)->getJson('/api/v1/restaurant/discounts')->assertForbidden();
        $this->withToken($editorToken)->withHeaders($headers)->getJson('/api/v1/restaurant/audit-logs')->assertForbidden();

        // 4. Cashier: allowed dashboard, FORBIDDEN catalog/staff/discounts/settings
        $this->app['auth']->forgetGuards();
        $cashierToken = $this->createMemberToken('cashier');
        $this->withToken($cashierToken)->withHeaders($headers)->getJson('/api/v1/restaurant/dashboard')->assertOk();
        $this->withToken($cashierToken)->withHeaders($headers)->postJson('/api/v1/restaurant/categories', ['name' => ['en' => 'Nope']])->assertForbidden();
        $this->withToken($cashierToken)->withHeaders($headers)->patchJson('/api/v1/restaurant/settings', ['tax_rate_bps' => 0])->assertForbidden();

        // 5. Kitchen Staff: FORBIDDEN dashboard, catalog, staff, discounts, audit
        $this->app['auth']->forgetGuards();
        $kitchenToken = $this->createMemberToken('kitchen_staff');
        $this->withToken($kitchenToken)->withHeaders($headers)->getJson('/api/v1/restaurant/dashboard')->assertForbidden();
        $this->withToken($kitchenToken)->withHeaders($headers)->getJson('/api/v1/restaurant/products')->assertForbidden();
        $this->withToken($kitchenToken)->withHeaders($headers)->patchJson("/api/v1/restaurant/categories/{$this->category->id}", ['name' => ['en' => 'No']])->assertForbidden();

        // 6. Read-only Staff (custom revoke of write permissions on manager): can GET profile/settings, CANNOT PATCH/POST/DELETE
        $this->app['auth']->forgetGuards();
        $readOnlyToken = $this->createMemberToken('cashier', [
            'revoke' => ['orders.manage', 'payments.manage'],
        ]);
        $this->withToken($readOnlyToken)->withHeaders($headers)->getJson('/api/v1/restaurant/profile')->assertOk();
        $this->withToken($readOnlyToken)->withHeaders($headers)->patchJson('/api/v1/restaurant/profile', ['city' => 'Blocked'])->assertForbidden();
        $this->withToken($readOnlyToken)->withHeaders($headers)->getJson('/api/v1/restaurant/audit-logs')->assertForbidden();

        // 7. AuditLogPolicy strictly forbids update/delete
        $log = AuditLog::create(['actor_type' => 'system', 'restaurant_id' => $this->restaurant->id, 'action' => 'test', 'created_at' => now()]);
        $this->assertFalse($owner->can('update', $log));
        $this->assertFalse($owner->can('delete', $log));
    }
}
