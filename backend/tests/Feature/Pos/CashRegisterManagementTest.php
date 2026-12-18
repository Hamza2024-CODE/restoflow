<?php

namespace Tests\Feature\Pos;

use App\Models\CashRegister;
use App\Models\Restaurant;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CashRegisterManagementTest extends TestCase
{
    use RefreshDatabase;

    private Restaurant $restaurant;

    private string $managerToken;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->restaurant = Restaurant::query()->where('slug', 'dar-el-yasmine')->firstOrFail();
        $this->managerToken = $this->postJson('/api/v1/auth/login', [
            'email' => 'owner@elyasmine.local',
            'password' => 'OwnerStrong!2026#',
            'client_app' => 'web',
        ])->assertOk()->json('token');
    }

    public function test_register_creation_unique_code_open_close_reconcile_and_duplicate_open_lock(): void
    {
        $createRes = $this->withToken($this->managerToken)
            ->postJson('/api/v1/restaurant/pos/registers', [
                'code' => 'POS-BAR',
                'name' => ['en' => 'Espresso Counter', 'fr' => 'Comptoir Cafe', 'ar' => 'كاونتر القهوة'],
                'location' => 'Main Floor',
            ])
            ->assertCreated();

        $registerUuid = $createRes->json('data.uuid');

        // Duplicate code fails cleanly
        $this->withToken($this->managerToken)
            ->postJson('/api/v1/restaurant/pos/registers', [
                'code' => 'POS-BAR',
                'name' => ['en' => 'Duplicate'],
            ])
            ->assertStatus(422);

        // Open shift with 25000 minor float
        $sessionUuid = $this->withToken($this->managerToken)
            ->postJson("/api/v1/restaurant/pos/registers/{$registerUuid}/open", ['opening_balance_minor' => 25000])
            ->assertCreated()
            ->json('data.uuid');

        // Attempting to open a second active shift on the same register -> 409 conflict
        $this->withToken($this->managerToken)
            ->postJson("/api/v1/restaurant/pos/registers/{$registerUuid}/open", ['opening_balance_minor' => 10000])
            ->assertStatus(409);

        // Close with 24500 actual -> cash_difference_minor = -500, status = reconciled (owner has reconcile perm)
        $this->withToken($this->managerToken)
            ->postJson("/api/v1/restaurant/pos/registers/{$registerUuid}/close", [
                'actual_cash_minor' => 24500,
                'closing_note' => 'End of evening check',
            ])
            ->assertOk()
            ->assertJsonPath('data.expected_cash_minor', 25000)
            ->assertJsonPath('data.actual_cash_minor', 24500)
            ->assertJsonPath('data.cash_difference_minor', -500)
            ->assertJsonPath('data.status', 'reconciled');

        // Re-closing already closed shift fails cleanly (422 no active open shift)
        $this->withToken($this->managerToken)
            ->postJson("/api/v1/restaurant/pos/registers/{$registerUuid}/close", ['actual_cash_minor' => 24500])
            ->assertStatus(422);

        $reg = CashRegister::withoutGlobalScopes()->where('uuid', $registerUuid)->firstOrFail();
        $this->assertSame('POS-BAR', $reg->code);
        $this->assertDatabaseHas('cash_register_sessions', ['uuid' => $sessionUuid, 'cash_difference_minor' => -500]);
    }
}
