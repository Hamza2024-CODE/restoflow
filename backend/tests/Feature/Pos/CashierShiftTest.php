<?php

namespace Tests\Feature\Pos;

use App\Enums\MembershipStatus;
use App\Models\CashRegister;
use App\Models\Restaurant;
use App\Models\RestaurantMembership;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CashierShiftTest extends TestCase
{
    use RefreshDatabase;

    public function test_cashier_cannot_close_another_cashiers_shift_but_supervisor_can_reconcile(): void
    {
        $this->seed(DatabaseSeeder::class);
        $restaurant = Restaurant::query()->where('slug', 'dar-el-yasmine')->firstOrFail();
        $register = CashRegister::withoutGlobalScopes()->where('restaurant_id', $restaurant->id)->firstOrFail();

        $cashierRole = Role::query()->where('name', 'cashier')->firstOrFail();
        $supervisorRole = Role::query()->where('name', 'supervisor')->firstOrFail();

        $cashier1Token = $this->postJson('/api/v1/auth/login', [
            'email' => 'pos.cashier@elyasmine.local',
            'password' => 'CashierStrong!2026#',
            'client_app' => 'web',
        ])->assertOk()->json('token');

        $cashier2 = User::factory()->create(['email' => 'cashier2@elyasmine.local']);
        RestaurantMembership::create([
            'restaurant_id' => $restaurant->id,
            'user_id' => $cashier2->id,
            'role_id' => $cashierRole->id,
            'status' => MembershipStatus::ACTIVE,
        ]);
        $cashier2Token = $cashier2->createToken('c2', ["tenant:{$restaurant->id}"])->plainTextToken;

        $supervisor = User::factory()->create(['email' => 'sup@elyasmine.local']);
        RestaurantMembership::create([
            'restaurant_id' => $restaurant->id,
            'user_id' => $supervisor->id,
            'role_id' => $supervisorRole->id,
            'status' => MembershipStatus::ACTIVE,
        ]);
        $supervisorToken = $supervisor->createToken('sup', ["tenant:{$restaurant->id}"])->plainTextToken;

        // Cashier 1 opens register
        $this->app['auth']->forgetGuards();
        $this->withToken($cashier1Token)
            ->postJson("/api/v1/restaurant/pos/registers/{$register->uuid}/open", ['opening_balance_minor' => 20000])
            ->assertCreated();

        // Cashier 2 must be blocked from closing Cashier 1's active shift -> 403
        $this->app['auth']->forgetGuards();
        $this->withToken($cashier2Token)
            ->postJson("/api/v1/restaurant/pos/registers/{$register->uuid}/close", ['actual_cash_minor' => 20000])
            ->assertForbidden();

        // Supervisor holding pos.registers.reconcile CAN close and reconcile Cashier 1's shift -> 200
        $this->app['auth']->forgetGuards();
        $this->withToken($supervisorToken)
            ->postJson("/api/v1/restaurant/pos/registers/{$register->uuid}/close", ['actual_cash_minor' => 20000])
            ->assertOk()
            ->assertJsonPath('data.status', 'reconciled');
    }
}
