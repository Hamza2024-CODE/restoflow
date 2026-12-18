<?php

namespace Tests\Feature\Pos;

use App\Enums\MembershipStatus;
use App\Enums\PaymentStatus;
use App\Models\CashRegister;
use App\Models\CashRegisterSession;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\RestaurantMembership;
use App\Models\RestaurantSetting;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PosRefundTest extends TestCase
{
    use RefreshDatabase;

    private Restaurant $restaurant;

    private string $cashierToken;

    private string $supervisorToken;

    private string $sessionUuid;

    private Product $product;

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
                'pos_refund_requires_approval' => true,
            ]);

        $register = CashRegister::withoutGlobalScopes()->where('restaurant_id', $this->restaurant->id)->firstOrFail();
        $this->product = Product::withoutGlobalScopes()->where('restaurant_id', $this->restaurant->id)->firstOrFail();
        $this->product->forceFill(['base_price_minor' => 100000])->save(); // +10% tax = 110000 total per unit

        $this->cashierToken = $this->postJson('/api/v1/auth/login', [
            'email' => 'pos.cashier@elyasmine.local',
            'password' => 'CashierStrong!2026#',
            'client_app' => 'web',
        ])->assertOk()->json('token');

        $supRole = Role::query()->where('name', 'supervisor')->firstOrFail();
        $sup = User::factory()->create(['email' => 'sup.refund@elyasmine.local']);
        RestaurantMembership::create([
            'restaurant_id' => $this->restaurant->id,
            'user_id' => $sup->id,
            'role_id' => $supRole->id,
            'status' => MembershipStatus::ACTIVE,
        ]);
        $this->supervisorToken = $sup->createToken('sup-ref', ["tenant:{$this->restaurant->id}"])->plainTextToken;

        $this->app['auth']->forgetGuards();
        $this->sessionUuid = $this->withToken($this->cashierToken)
            ->postJson("/api/v1/restaurant/pos/registers/{$register->uuid}/open", ['opening_balance_minor' => 10000])
            ->assertCreated()
            ->json('data.uuid');
    }

    public function test_item_refund_approval_workflow_tax_reversal_and_overrefund_guards(): void
    {
        // Order 2 units -> subtotal 200000, tax 20000, total 220000 cash
        $orderRes = $this->withToken($this->cashierToken)
            ->postJson('/api/v1/restaurant/pos/checkout', [
                'order_type' => 'takeaway',
                'register_session_uuid' => $this->sessionUuid,
                'items' => [['product_id' => $this->product->id, 'quantity' => 2]],
                'payments' => [['method' => 'cash', 'amount_minor' => 220000, 'received_minor' => 220000]],
            ])
            ->assertCreated();

        $orderUuid = $orderRes->json('data.uuid');
        $orderItemId = $orderRes->json('data.items.0.id');

        // 1. Cashier requests item-level refund for 1 unit (110000 minor including 10000 tax) -> pending_approval
        $reqRes = $this->withToken($this->cashierToken)
            ->postJson("/api/v1/restaurant/pos/orders/{$orderUuid}/refunds", [
                'refund_type' => 'item',
                'register_session_uuid' => $this->sessionUuid,
                'reason' => 'Guest cancelled second plate',
                'items' => [['order_item_id' => $orderItemId, 'quantity' => 1]],
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending_approval')
            ->assertJsonPath('data.amount_minor', 110000)
            ->assertJsonPath('data.tax_reversed_minor', 10000)
            ->assertJsonPath('data.is_manual_settlement', true);

        $refundUuid = $reqRes->json('data.uuid');

        // Cashier CANNOT approve their own refund -> 403
        $this->withToken($this->cashierToken)
            ->postJson("/api/v1/restaurant/pos/refunds/{$refundUuid}/approve")
            ->assertForbidden();

        // Duplicate refund exceeding remaining unreserved balance (tries 150000 when only 110000 unreserved) -> 422
        $this->withToken($this->cashierToken)
            ->postJson("/api/v1/restaurant/pos/orders/{$orderUuid}/refunds", [
                'refund_type' => 'partial',
                'amount_minor' => 150000,
                'reason' => 'Duplicate probe',
            ])
            ->assertStatus(422);

        // 2. Supervisor approves refund -> updates order to partially_refunded and deducts drawer cash 10000+220000-110000 = 120000
        $this->app['auth']->forgetGuards();
        $this->withToken($this->supervisorToken)
            ->postJson("/api/v1/restaurant/pos/refunds/{$refundUuid}/approve", [
                'register_session_uuid' => $this->sessionUuid,
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.order.payment_status', PaymentStatus::PARTIALLY_REFUNDED->value);

        $session = CashRegisterSession::withoutGlobalScopes()->where('uuid', $this->sessionUuid)->firstOrFail();
        $this->assertSame(120000, (int) $session->expected_cash_minor);

        // Approving same refund a second time -> 409 conflict
        $this->withToken($this->supervisorToken)
            ->postJson("/api/v1/restaurant/pos/refunds/{$refundUuid}/approve")
            ->assertStatus(409);

        // 3. Supervisor processes remaining 110000 directly -> order becomes REFUNDED
        $this->withToken($this->supervisorToken)
            ->postJson("/api/v1/restaurant/pos/orders/{$orderUuid}/refunds", [
                'refund_type' => 'full',
                'register_session_uuid' => $this->sessionUuid,
                'reason' => 'Remaining refund settled',
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.amount_minor', 110000)
            ->assertJsonPath('data.order.payment_status', PaymentStatus::REFUNDED->value);

        // Original order record remains intact (never deleted), drawer balance back to 10000 opening float
        $this->assertSame(10000, (int) $session->fresh()->expected_cash_minor);
    }
}
