<?php

namespace Tests\Feature\Pos;

use App\Enums\MembershipStatus;
use App\Models\CashRegister;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\RestaurantMembership;
use App\Models\RestaurantSetting;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PosRbacTest extends TestCase
{
    use RefreshDatabase;

    private Restaurant $restaurant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->restaurant = Restaurant::query()->where('slug', 'dar-el-yasmine')->firstOrFail();
    }

    private function tokenForRole(string $roleName): string
    {
        $role = Role::query()->where('name', $roleName)->firstOrFail();
        $user = User::factory()->create();
        RestaurantMembership::create([
            'restaurant_id' => $this->restaurant->id,
            'user_id' => $user->id,
            'role_id' => $role->id,
            'status' => MembershipStatus::ACTIVE,
        ]);

        return $user->createToken("pos-rbac-{$roleName}", ["tenant:{$this->restaurant->id}"])->plainTextToken;
    }

    public function test_pos_rbac_matrix_blocks_kitchen_staff_and_restricts_cashier_privileges(): void
    {
        $register = CashRegister::withoutGlobalScopes()->where('restaurant_id', $this->restaurant->id)->firstOrFail();
        $product = Product::withoutGlobalScopes()->where('restaurant_id', $this->restaurant->id)->firstOrFail();

        // 1. Unauthenticated -> 401
        $this->getJson('/api/v1/restaurant/pos/catalog')->assertUnauthorized();
        $this->postJson('/api/v1/restaurant/pos/checkout')->assertUnauthorized();

        // 2. Kitchen Staff -> ZERO POS financial access by default (403)
        $kitchenToken = $this->tokenForRole('kitchen_staff');
        $this->withToken($kitchenToken)->getJson('/api/v1/restaurant/pos/catalog')->assertForbidden();
        $this->withToken($kitchenToken)->getJson('/api/v1/restaurant/pos/registers')->assertForbidden();
        $this->withToken($kitchenToken)->postJson('/api/v1/restaurant/pos/checkout')->assertForbidden();
        $this->withToken($kitchenToken)->getJson('/api/v1/restaurant/pos/reports/daily')->assertForbidden();

        // 3. Cashier -> allowed catalog/checkout/open register; FORBIDDEN create register & daily executive reports
        $this->app['auth']->forgetGuards();
        $cashierToken = $this->tokenForRole('cashier');
        $this->withToken($cashierToken)->getJson('/api/v1/restaurant/pos/catalog')->assertOk();
        $this->withToken($cashierToken)->getJson('/api/v1/restaurant/pos/registers')->assertOk();
        $this->withToken($cashierToken)->getJson('/api/v1/restaurant/pos/reports/daily')->assertForbidden();
        $this->withToken($cashierToken)->postJson('/api/v1/restaurant/pos/registers', [
            'code' => 'CASH-NEW', 'name' => ['en' => 'Nope'],
        ])->assertForbidden();

        // 4. Supervisor -> allowed daily reports, discount override, refund approve, register reconcile; FORBIDDEN register creation
        RestaurantSetting::withoutGlobalScopes()
            ->where('restaurant_id', $this->restaurant->id)
            ->update(['tax_rate_bps' => 0, 'service_charge_bps' => 0, 'pos_max_cashier_discount_bps' => 1000]);

        $this->app['auth']->forgetGuards();
        $supervisorToken = $this->tokenForRole('supervisor');
        $this->withToken($supervisorToken)->getJson('/api/v1/restaurant/pos/reports/daily')->assertOk();
        $this->withToken($supervisorToken)->postJson("/api/v1/restaurant/pos/registers/{$register->uuid}/open", [
            'opening_balance_minor' => 0,
        ])->assertCreated();

        $discountedTotal = (int) intdiv(((int) $product->base_price_minor) * 5000 * 2 + 10000, 20000);
        $this->withToken($supervisorToken)->postJson('/api/v1/restaurant/pos/checkout', [
            'order_type' => 'takeaway',
            'custom_discount_type' => 'percentage_bps',
            'custom_discount_value' => 5000, // 50% override allowed for supervisor
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [[
                'method' => 'manual_card',
                'amount_minor' => $discountedTotal,
            ]],
        ])->assertCreated();

        $this->withToken($supervisorToken)->postJson('/api/v1/restaurant/pos/registers', [
            'code' => 'SUP-NEW', 'name' => ['en' => 'Nope'],
        ])->assertForbidden();
    }
}
