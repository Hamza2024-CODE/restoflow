<?php

namespace Tests\Feature\Pos;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\CashRegister;
use App\Models\Discount;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\RestaurantSetting;
use App\Models\RestaurantTable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PosCheckoutTest extends TestCase
{
    use RefreshDatabase;

    private Restaurant $restaurant;

    private string $cashierToken;

    private CashRegister $register;

    private Product $product;

    private RestaurantTable $table;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->restaurant = Restaurant::query()->where('slug', 'dar-el-yasmine')->firstOrFail();

        RestaurantSetting::withoutGlobalScopes()
            ->where('restaurant_id', $this->restaurant->id)
            ->update([
                'tax_rate_bps' => 1000, // 10%
                'tax_inclusive' => false,
                'service_charge_bps' => 0,
                'pos_require_open_register' => true,
                'pos_max_cashier_discount_bps' => 1000, // 10% max for cashier
            ]);

        $this->register = CashRegister::withoutGlobalScopes()
            ->where('restaurant_id', $this->restaurant->id)
            ->firstOrFail();

        $this->product = Product::withoutGlobalScopes()
            ->where('restaurant_id', $this->restaurant->id)
            ->where('is_available', true)
            ->firstOrFail();

        $this->table = RestaurantTable::withoutGlobalScopes()
            ->where('restaurant_id', $this->restaurant->id)
            ->where('is_active', true)
            ->where('status', 'available')
            ->firstOrFail();

        $this->cashierToken = $this->postJson('/api/v1/auth/login', [
            'email' => 'pos.cashier@elyasmine.local',
            'password' => 'CashierStrong!2026#',
            'client_app' => 'web',
        ])->assertOk()->json('token');
    }

    public function test_pos_checkout_requires_open_shift_ignores_tampered_client_prices_and_assigns_table(): void
    {
        $basePrice = (int) $this->product->base_price_minor;
        // 2 items -> subtotal = 2 * basePrice; 10% tax = round(subtotal * 0.1)
        $expectedSubtotal = $basePrice * 2;
        $expectedTax = (int) intdiv($expectedSubtotal * 1000 * 2 + 10000, 20000);
        $expectedTotal = $expectedSubtotal + $expectedTax;

        // Without open shift -> 422
        $this->withToken($this->cashierToken)
            ->postJson('/api/v1/restaurant/pos/checkout', [
                'order_type' => 'dine_in',
                'table_id' => $this->table->id,
                'items' => [['product_id' => $this->product->id, 'quantity' => 2, 'unit_price_minor' => 1]],
                'payments' => [['method' => 'cash', 'amount_minor' => 1]],
            ])
            ->assertStatus(422);

        // Open shift with 10000 opening float
        $sessionUuid = $this->withToken($this->cashierToken)
            ->postJson("/api/v1/restaurant/pos/registers/{$this->register->uuid}/open", ['opening_balance_minor' => 10000])
            ->assertCreated()
            ->json('data.uuid');

        // Cashier tries manual 50% discount override above 10% limit -> 422
        $this->withToken($this->cashierToken)
            ->postJson('/api/v1/restaurant/pos/checkout', [
                'order_type' => 'takeaway',
                'register_session_uuid' => $sessionUuid,
                'custom_discount_type' => 'percentage_bps',
                'custom_discount_value' => 5000,
                'items' => [['product_id' => $this->product->id, 'quantity' => 2]],
                'payments' => [['method' => 'cash', 'amount_minor' => 1000]],
            ])
            ->assertStatus(422);

        // Client attempts tampered price (unit_price_minor: 1, total_minor: 1) -> server ignores and enforces $expectedTotal!
        $res = $this->withToken($this->cashierToken)
            ->postJson('/api/v1/restaurant/pos/checkout', [
                'order_type' => 'dine_in',
                'table_id' => $this->table->id,
                'register_session_uuid' => $sessionUuid,
                'unit_price_minor' => 1,
                'total_minor' => 1,
                'items' => [['product_id' => $this->product->id, 'quantity' => 2, 'notes' => 'Well done']],
                'payments' => [[
                    'method' => 'cash',
                    'amount_minor' => $expectedTotal,
                    'received_minor' => $expectedTotal + 5000,
                ]],
            ])
            ->assertCreated();

        $res->assertJsonPath('data.subtotal_minor', $expectedSubtotal)
            ->assertJsonPath('data.tax_minor', $expectedTax)
            ->assertJsonPath('data.total_minor', $expectedTotal)
            ->assertJsonPath('data.paid_minor', $expectedTotal)
            ->assertJsonPath('data.change_due_minor', 5000)
            ->assertJsonPath('data.payment_status', PaymentStatus::PAID->value)
            ->assertJsonPath('data.status', OrderStatus::ACCEPTED->value)
            ->assertJsonPath('receipt.order_number', $res->json('data.order_number'));

        // Table automatically marked occupied
        $this->assertSame('occupied', $this->table->fresh()->status);

        // Second dine-in order attempting occupied table without allow_occupied_table fails cleanly
        $this->withToken($this->cashierToken)
            ->postJson('/api/v1/restaurant/pos/checkout', [
                'order_type' => 'dine_in',
                'table_id' => $this->table->id,
                'register_session_uuid' => $sessionUuid,
                'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
                'payments' => [['method' => 'cash', 'amount_minor' => $basePrice]],
            ])
            ->assertStatus(422);

        // Hold and release cart flow
        $held = $this->withToken($this->cashierToken)
            ->postJson('/api/v1/restaurant/pos/held-carts', [
                'label' => 'VIP Hold',
                'order_type' => 'takeaway',
                'cart_payload' => ['items' => [['product_id' => $this->product->id, 'quantity' => 1]]],
            ])
            ->assertCreated();

        $this->withToken($this->cashierToken)
            ->deleteJson('/api/v1/restaurant/pos/held-carts/'.$held->json('data.uuid'))
            ->assertOk();
    }

    public function test_pos_checkout_with_coupon_and_drawerless_mode(): void
    {
        RestaurantSetting::withoutGlobalScopes()
            ->where('restaurant_id', $this->restaurant->id)
            ->update([
                'tax_rate_bps' => 0,
                'service_charge_bps' => 0,
                'pos_require_open_register' => false,
            ]);

        Discount::create([
            'restaurant_id' => $this->restaurant->id,
            'code' => 'POS200',
            'name' => ['en' => '200 Fixed'],
            'discount_type' => 'fixed_minor',
            'value' => 20000,
            'min_order_minor' => 10000,
            'is_active' => true,
        ]);

        $totalAfterDiscount = max(0, (int) $this->product->base_price_minor - 20000);

        // Using manual_card without an active register session succeeds when pos_require_open_register=false
        $this->withToken($this->cashierToken)
            ->postJson('/api/v1/restaurant/pos/checkout', [
                'order_type' => 'takeaway',
                'coupon_code' => 'POS200',
                'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
                'payments' => [['method' => 'manual_card', 'amount_minor' => $totalAfterDiscount, 'external_reference' => 'TPE-8891']],
            ])
            ->assertCreated()
            ->assertJsonPath('data.discount_minor', 20000)
            ->assertJsonPath('data.total_minor', $totalAfterDiscount);
    }
}
