<?php

namespace Tests\Feature\Pos;

use App\Models\CashRegister;
use App\Models\CashRegisterTransaction;
use App\Models\Restaurant;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class CashRegisterLedgerTest extends TestCase
{
    use RefreshDatabase;

    public function test_ledger_entries_are_immutable_append_only_and_track_cash_in_out(): void
    {
        $this->seed(DatabaseSeeder::class);
        $restaurant = Restaurant::query()->where('slug', 'dar-el-yasmine')->firstOrFail();
        $register = CashRegister::withoutGlobalScopes()->where('restaurant_id', $restaurant->id)->firstOrFail();

        $token = $this->postJson('/api/v1/auth/login', [
            'email' => 'pos.cashier@elyasmine.local',
            'password' => 'CashierStrong!2026#',
            'client_app' => 'web',
        ])->assertOk()->json('token');

        $sessionUuid = $this->withToken($token)
            ->postJson("/api/v1/restaurant/pos/registers/{$register->uuid}/open", ['opening_balance_minor' => 50000])
            ->assertCreated()
            ->json('data.uuid');

        // Cash in +20000 -> expected 70000
        $this->withToken($token)
            ->postJson("/api/v1/restaurant/pos/register-sessions/{$sessionUuid}/cash-in", [
                'amount_minor' => 20000,
                'reason' => 'Small change replenishment',
            ])
            ->assertCreated()
            ->assertJsonPath('data.balance_after_minor', 70000);

        // Cash out 15000 -> expected 55000
        $this->withToken($token)
            ->postJson("/api/v1/restaurant/pos/register-sessions/{$sessionUuid}/cash-out", [
                'amount_minor' => 15000,
                'reason' => 'Ice delivery petty cash',
            ])
            ->assertCreated()
            ->assertJsonPath('data.balance_after_minor', 55000);

        // Over-drawing cash out beyond 55000 fails cleanly with 422
        $this->withToken($token)
            ->postJson("/api/v1/restaurant/pos/register-sessions/{$sessionUuid}/cash-out", [
                'amount_minor' => 999999,
                'reason' => 'Invalid draw',
            ])
            ->assertStatus(422);

        $report = $this->withToken($token)
            ->getJson("/api/v1/restaurant/pos/register-sessions/{$sessionUuid}/report")
            ->assertOk();

        $report->assertJsonPath('data.summary.opening_balance_minor', 50000)
            ->assertJsonPath('data.summary.cash_in_minor', 20000)
            ->assertJsonPath('data.summary.cash_out_minor', 15000)
            ->assertJsonPath('data.summary.expected_cash_minor', 55000);

        // Ledger entry immutability guard at ORM boundary
        $tx = CashRegisterTransaction::withoutGlobalScopes()->firstOrFail();

        $this->expectException(LogicException::class);
        $tx->forceFill(['amount_minor' => 1])->save();
    }
}
