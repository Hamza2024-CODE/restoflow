<?php

namespace Tests\Feature\Pos;

use App\Models\CashRegister;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\RestaurantSetting;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PosSalesReportingTest extends TestCase
{
    use RefreshDatabase;

    public function test_daily_pos_report_aggregates_gross_discounts_tax_refunds_net_cashier_register_and_methods(): void
    {
        $this->seed(DatabaseSeeder::class);
        $restaurant = Restaurant::query()->where('slug', 'dar-el-yasmine')->firstOrFail();

        RestaurantSetting::withoutGlobalScopes()
            ->where('restaurant_id', $restaurant->id)
            ->update(['tax_rate_bps' => 1000, 'tax_inclusive' => false, 'service_charge_bps' => 0]);

        $register = CashRegister::withoutGlobalScopes()->where('restaurant_id', $restaurant->id)->firstOrFail();
        $product = Product::withoutGlobalScopes()->where('restaurant_id', $restaurant->id)->firstOrFail();
        $product->forceFill(['base_price_minor' => 100000])->save(); // 100000 + 10% = 110000

        $ownerToken = $this->postJson('/api/v1/auth/login', [
            'email' => 'owner@elyasmine.local',
            'password' => 'OwnerStrong!2026#',
            'client_app' => 'web',
        ])->assertOk()->json('token');

        $sessionUuid = $this->withToken($ownerToken)
            ->postJson("/api/v1/restaurant/pos/registers/{$register->uuid}/open", ['opening_balance_minor' => 10000])
            ->assertCreated()
            ->json('data.uuid');

        // Cash in +5000, Cash out -2000
        $this->withToken($ownerToken)->postJson("/api/v1/restaurant/pos/register-sessions/{$sessionUuid}/cash-in", ['amount_minor' => 5000, 'reason' => 'Float add'])->assertCreated();
        $this->withToken($ownerToken)->postJson("/api/v1/restaurant/pos/register-sessions/{$sessionUuid}/cash-out", ['amount_minor' => 2000, 'reason' => 'Drawer expense'])->assertCreated();

        // Order 1: 100000 gross, 10000 tax, 110000 total split (cash 60000 + manual_card 50000)
        $o1 = $this->withToken($ownerToken)
            ->postJson('/api/v1/restaurant/pos/checkout', [
                'order_type' => 'takeaway',
                'register_session_uuid' => $sessionUuid,
                'items' => [['product_id' => $product->id, 'quantity' => 1]],
                'payments' => [
                    ['method' => 'cash', 'amount_minor' => 60000],
                    ['method' => 'manual_card', 'amount_minor' => 50000],
                ],
            ])
            ->assertCreated();

        // Partial refund of 22000 on Order 1 cash payment (2000 tax reversed)
        $this->withToken($ownerToken)
            ->postJson('/api/v1/restaurant/pos/orders/'.$o1->json('data.uuid').'/refunds', [
                'refund_type' => 'partial',
                'amount_minor' => 22000,
                'payment_method' => 'cash',
                'register_session_uuid' => $sessionUuid,
                'reason' => 'Damaged side item',
            ])
            ->assertCreated();

        $report = $this->withToken($ownerToken)
            ->getJson('/api/v1/restaurant/pos/reports/daily?date='.now()->toDateString())
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'definitions' => ['gross_sales', 'net_sales'],
                    'summary' => ['orders_count', 'gross_sales_minor', 'discounts_minor', 'refunds_minor', 'net_sales_minor', 'tax_total_minor', 'cash_in_minor', 'cash_out_minor'],
                    'by_payment_method',
                    'by_cashier',
                    'by_register',
                ],
            ]);

        $report->assertJsonPath('data.summary.orders_count', 1)
            ->assertJsonPath('data.summary.gross_sales_minor', 100000)
            ->assertJsonPath('data.summary.billed_total_minor', 110000)
            ->assertJsonPath('data.summary.refunds_minor', 22000)
            ->assertJsonPath('data.summary.net_sales_minor', 88000) // 110000 - 22000
            ->assertJsonPath('data.summary.tax_total_minor', 8000) // 10000 - 2000 reversed
            ->assertJsonPath('data.summary.cash_in_minor', 5000)
            ->assertJsonPath('data.summary.cash_out_minor', 2000);

        $this->assertNotEmpty($report->json('data.by_payment_method'));
        $this->assertNotEmpty($report->json('data.by_cashier'));
        $this->assertNotEmpty($report->json('data.by_register'));
    }
}
