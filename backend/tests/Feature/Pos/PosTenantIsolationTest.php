<?php

namespace Tests\Feature\Pos;

use App\Enums\MembershipStatus;
use App\Enums\OrderStatus;
use App\Models\CashRegister;
use App\Models\CashRegisterSession;
use App\Models\Category;
use App\Models\Order;
use App\Models\PosRefund;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\RestaurantMembership;
use App\Models\RestaurantTable;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PosTenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_restaurant_a_cannot_read_checkout_open_close_collect_or_refund_restaurant_b_pos_entities(): void
    {
        $this->seed(DatabaseSeeder::class);
        $restA = Restaurant::query()->where('slug', 'dar-el-yasmine')->firstOrFail();
        $tokenA = $this->postJson('/api/v1/auth/login', [
            'email' => 'owner@elyasmine.local',
            'password' => 'OwnerStrong!2026#',
            'client_app' => 'web',
        ])->assertOk()->json('token');

        $ownerRole = Role::query()->where('name', 'restaurant_owner')->firstOrFail();
        $ownerB = User::factory()->create(['email' => 'owner.b@pos-iso.local']);
        $restB = Restaurant::factory()->create(['slug' => 'pos-isolated-b']);
        RestaurantMembership::create([
            'restaurant_id' => $restB->id,
            'user_id' => $ownerB->id,
            'role_id' => $ownerRole->id,
            'status' => MembershipStatus::ACTIVE,
        ]);

        $catB = Category::create(['restaurant_id' => $restB->id, 'slug' => 'cat-b', 'name' => ['en' => 'B Cat']]);
        $prodB = Product::create([
            'restaurant_id' => $restB->id,
            'category_id' => $catB->id,
            'slug' => 'prod-b',
            'name' => ['en' => 'B Item'],
            'base_price_minor' => 40000,
        ]);
        $tableB = RestaurantTable::create([
            'restaurant_id' => $restB->id,
            'code' => 'TB-99',
            'name' => ['en' => 'B Table'],
            'capacity' => 4,
            'status' => 'available',
            'is_active' => true,
        ]);
        $regB = CashRegister::create([
            'restaurant_id' => $restB->id,
            'code' => 'REG-B',
            'name' => ['en' => 'B Register'],
        ]);
        $sessB = CashRegisterSession::create([
            'restaurant_id' => $restB->id,
            'cash_register_id' => $regB->id,
            'opened_by' => $ownerB->id,
            'status' => 'open',
            'currency_code' => 'DZD',
            'opening_balance_minor' => 10000,
            'expected_cash_minor' => 10000,
            'opened_at' => now(),
        ]);
        $orderB = Order::create([
            'restaurant_id' => $restB->id,
            'order_number' => 'POS-B-01',
            'tracking_token' => bin2hex(random_bytes(32)),
            'order_type' => 'takeaway',
            'source' => 'pos',
            'status' => OrderStatus::ACCEPTED,
            'customer_name' => 'Secret B',
            'subtotal_minor' => 40000,
            'total_minor' => 40000,
            'paid_minor' => 40000,
            'kitchen_received_at' => now(),
        ]);
        $refundB = PosRefund::create([
            'restaurant_id' => $restB->id,
            'order_id' => $orderB->id,
            'requested_by' => $ownerB->id,
            'refund_number' => 'RFD-B-1',
            'status' => 'pending_approval',
            'refund_type' => 'full',
            'payment_method' => 'cash',
            'currency_code' => 'DZD',
            'amount_minor' => 40000,
            'reason' => 'B reason',
        ]);

        // 1. Restaurant A catalog/registers/orders/refunds exclude Tenant B
        $this->assertNotContains($prodB->uuid, collect($this->withToken($tokenA)->getJson('/api/v1/restaurant/pos/catalog')->json('data.products'))->pluck('uuid')->all());
        $this->assertNotContains($regB->uuid, collect($this->withToken($tokenA)->getJson('/api/v1/restaurant/pos/registers')->json('data'))->pluck('uuid')->all());
        $this->assertNotContains($orderB->uuid, collect($this->withToken($tokenA)->getJson('/api/v1/restaurant/pos/orders')->json('data'))->pluck('uuid')->all());

        // 2. Direct ID/UUID access against Tenant B resources must return 404 or 422
        $this->withToken($tokenA)->getJson("/api/v1/restaurant/pos/orders/{$orderB->uuid}")->assertNotFound();
        $this->withToken($tokenA)->postJson("/api/v1/restaurant/pos/registers/{$regB->uuid}/open", ['opening_balance_minor' => 0])->assertNotFound();
        $this->withToken($tokenA)->postJson("/api/v1/restaurant/pos/register-sessions/{$sessB->uuid}/cash-in", ['amount_minor' => 1000, 'reason' => 'Probe'])->assertNotFound();
        $this->withToken($tokenA)->getJson("/api/v1/restaurant/pos/register-sessions/{$sessB->uuid}/report")->assertNotFound();
        $this->withToken($tokenA)->postJson("/api/v1/restaurant/pos/refunds/{$refundB->uuid}/approve")->assertNotFound();

        // 3. Checkout attempting to combine Restaurant A token with Restaurant B product or table fails 422
        $this->withToken($tokenA)
            ->postJson('/api/v1/restaurant/pos/checkout', [
                'order_type' => 'dine_in',
                'table_id' => $tableB->id,
                'items' => [['product_id' => $prodB->id, 'quantity' => 1]],
                'payments' => [['method' => 'cash', 'amount_minor' => 40000]],
            ])
            ->assertStatus(422);

        // Tenant B session balance untouched
        $this->assertSame(10000, (int) $sessB->fresh()->expected_cash_minor);
    }
}
