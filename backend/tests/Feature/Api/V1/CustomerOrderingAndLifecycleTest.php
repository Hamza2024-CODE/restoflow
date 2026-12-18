<?php

namespace Tests\Feature\Api\V1;

use App\Enums\MembershipStatus;
use App\Enums\OrderStatus;
use App\Enums\QrType;
use App\Enums\RestaurantStatus;
use App\Models\Category;
use App\Models\Discount;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductExtra;
use App\Models\ProductVariation;
use App\Models\QrCode;
use App\Models\Restaurant;
use App\Models\RestaurantMembership;
use App\Models\RestaurantSetting;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class CustomerOrderingAndLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private Restaurant $restA;

    private string $tokenA;

    private Restaurant $restB;

    private string $tokenB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->restA = Restaurant::query()->where('slug', 'dar-el-yasmine')->firstOrFail();
        $this->tokenA = $this->postJson('/api/v1/auth/login', [
            'email' => 'owner@elyasmine.local',
            'password' => 'OwnerStrong!2026#',
            'client_app' => 'web',
        ])->assertOk()->json('token');

        $ownerRole = Role::query()->where('name', 'restaurant_owner')->firstOrFail();
        $ownerB = User::factory()->create(['email' => 'owner.b@orders.local']);
        $this->restB = Restaurant::factory()->create(['slug' => 'order-isolated-b']);
        RestaurantMembership::create([
            'restaurant_id' => $this->restB->id,
            'user_id' => $ownerB->id,
            'role_id' => $ownerRole->id,
            'status' => MembershipStatus::ACTIVE,
        ]);

        $this->app['auth']->forgetGuards();
        $this->tokenB = $this->postJson('/api/v1/auth/login', [
            'email' => 'owner.b@orders.local',
            'password' => 'StrongPass!2026',
            'client_app' => 'web',
        ])->assertOk()->json('token');
        $this->app['auth']->forgetGuards();
    }

    public function test_authoritative_pricing_variations_extras_coupons_snapshots_and_idempotency(): void
    {
        RestaurantSetting::withoutGlobalScopes()
            ->where('restaurant_id', $this->restA->id)
            ->update([
                'tax_rate_bps' => 1000, // 10%
                'tax_inclusive' => false,
                'service_charge_bps' => 500, // 5%
                'auto_accept_orders' => false,
            ]);

        $tableQr = QrCode::withoutGlobalScopes()
            ->where('restaurant_id', $this->restA->id)
            ->where('qr_type', QrType::TABLE->value)
            ->firstOrFail();

        $lamb = Product::withoutGlobalScopes()
            ->where('restaurant_id', $this->restA->id)
            ->where('sku', 'DEY-GRL-01')
            ->firstOrFail();

        $chefVar = ProductVariation::withoutGlobalScopes()
            ->where('product_id', $lamb->id)
            ->where('price_minor', 350000)
            ->firstOrFail();

        $extra = ProductExtra::withoutGlobalScopes()
            ->where('product_id', $lamb->id)
            ->firstOrFail(); // 45000

        $discount = Discount::create([
            'restaurant_id' => $this->restA->id,
            'code' => 'YASMINE10',
            'name' => ['en' => '10% Off'],
            'discount_type' => 'percentage_bps',
            'value' => 1000, // 10%
            'min_order_minor' => 100000,
            'max_discount_minor' => 100000,
            'usage_limit' => 2,
            'is_active' => true,
        ]);

        // Qty 2 * (350000 + 2 * 45000) = 2 * 440000 = 880000
        // Discount 10% = 88000 (<= max 100000) -> taxable = 792000
        // Tax 10% = 79200, Service 5% = 39600 -> Total = 792000 + 79200 + 39600 = 910800
        $payload = [
            'qr_token' => $tableQr->token,
            'order_type' => 'dine_in',
            'customer_name' => 'Amine Bensaid',
            'customer_phone' => '+213551112233',
            'customer_notes' => 'Medium rare please',
            'coupon_code' => 'yasmine10',
            'locale' => 'fr',
            'items' => [
                [
                    'product_uuid' => $lamb->uuid,
                    'variation_id' => $chefVar->id,
                    'quantity' => 2,
                    'notes' => 'Extra sauce',
                    'extras' => [
                        ['extra_id' => $extra->id, 'quantity' => 2],
                    ],
                ],
            ],
        ];

        $this->postJson('/api/v1/public/orders/preview-totals', $payload)
            ->assertOk()
            ->assertJsonPath('data.subtotal_minor', 880000)
            ->assertJsonPath('data.discount_minor', 88000)
            ->assertJsonPath('data.tax_minor', 79200)
            ->assertJsonPath('data.service_charge_minor', 39600)
            ->assertJsonPath('data.total_minor', 910800);

        $idempotencyKey = 'checkout-attempt-uuid-0001';
        $created = $this->withHeader('Idempotency-Key', $idempotencyKey)
            ->postJson('/api/v1/public/orders', $payload)
            ->assertCreated()
            ->assertJsonPath('idempotent_replay', false)
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.order_type', 'dine_in')
            ->assertJsonPath('data.total_minor', 910800)
            ->assertJsonPath('data.customer_phone_masked', '***********33');

        $trackingToken = $created->json('data.tracking_token');
        $orderNumber = $created->json('data.order_number');
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $trackingToken);

        // Idempotent replay with identical key returns 200 without duplicating order or incrementing coupon twice
        $this->withHeader('Idempotency-Key', $idempotencyKey)
            ->postJson('/api/v1/public/orders', $payload)
            ->assertOk()
            ->assertJsonPath('idempotent_replay', true)
            ->assertJsonPath('data.order_number', $orderNumber);

        $this->assertSame(1, Order::withoutGlobalScopes()->where('restaurant_id', $this->restA->id)->count());
        $this->assertSame(1, (int) $discount->fresh()->used_count);

        // Reusing same Idempotency-Key with modified cart returns 409 Conflict
        $altered = $payload;
        $altered['items'][0]['quantity'] = 3;
        $this->withHeader('Idempotency-Key', $idempotencyKey)
            ->postJson('/api/v1/public/orders', $altered)
            ->assertStatus(409);

        // Verify notifications integration recorded DB notification
        $this->assertDatabaseHas('notifications', [
            'restaurant_id' => $this->restA->id,
            'type' => 'App\\Notifications\\OrderCreatedNotification',
        ]);

        // Mutate product name and price AFTER checkout -> tracked snapshot stays untouched
        $lamb->update([
            'name' => ['en' => 'Renamed Dish', 'fr' => 'Plat Renomme', 'ar' => 'طبق معدل'],
            'base_price_minor' => 999900,
        ]);
        $chefVar->update(['price_minor' => 888800]);

        $tracked = $this->getJson("/api/v1/public/orders/track/{$trackingToken}")
            ->assertOk()
            ->assertJsonPath('data.items.0.unit_price_minor', 350000)
            ->assertJsonPath('data.items.0.line_total_minor', 880000)
            ->assertJsonPath('data.items.0.product_name.en', 'Charred Lamb Medallions');

        $this->assertArrayNotHasKey('id', $tracked->json('data'));
        $this->assertArrayNotHasKey('customer_phone', $tracked->json('data'));
    }

    public function test_order_lifecycle_state_transitions_and_guest_cancel_rules(): void
    {
        $headersA = ['X-Restaurant-Id' => (string) $this->restA->id];
        $tableQr = QrCode::withoutGlobalScopes()->where('restaurant_id', $this->restA->id)->where('qr_type', 'table')->firstOrFail();
        $lamb = Product::withoutGlobalScopes()->where('restaurant_id', $this->restA->id)->where('sku', 'DEY-GRL-01')->firstOrFail();

        $checkoutA = $this->postJson('/api/v1/public/orders', [
            'qr_token' => $tableQr->token,
            'customer_name' => 'Guest One',
            'customer_phone' => '+213550101010',
            'items' => [['product_uuid' => $lamb->uuid, 'quantity' => 1]],
        ])->assertCreated();

        $orderId = Order::withoutGlobalScopes()->where('tracking_token', $checkoutA->json('data.tracking_token'))->value('id');
        $trackingA = $checkoutA->json('data.tracking_token');

        // Kitchen staff can view and advance kitchen states (accepted -> preparing -> ready), NOT reject/complete
        $this->app['auth']->forgetGuards();
        $kitchenToken = $this->postJson('/api/v1/auth/login', [
            'email' => 'kitchen@elyasmine.local',
            'password' => 'KitchenStrong!2026#',
            'client_app' => 'web',
        ])->assertOk()->json('token');
        $this->app['auth']->forgetGuards();

        // Invalid jump pending -> ready rejected with 422
        $this->withToken($kitchenToken)->withHeaders($headersA)
            ->patchJson("/api/v1/restaurant/orders/{$orderId}/status", ['status' => 'ready'])
            ->assertStatus(422);

        $this->withToken($kitchenToken)->withHeaders($headersA)
            ->patchJson("/api/v1/restaurant/orders/{$orderId}/status", ['status' => 'accepted'])
            ->assertOk()
            ->assertJsonPath('data.status', OrderStatus::ACCEPTED->value);

        // Once accepted, guest can no longer cancel via tracking token
        $this->postJson("/api/v1/public/orders/track/{$trackingA}/cancel")
            ->assertStatus(422);

        $this->withToken($kitchenToken)->withHeaders($headersA)
            ->patchJson("/api/v1/restaurant/orders/{$orderId}/status", ['status' => 'preparing'])
            ->assertOk();

        $this->withToken($kitchenToken)->withHeaders($headersA)
            ->patchJson("/api/v1/restaurant/orders/{$orderId}/status", ['status' => 'ready'])
            ->assertOk();

        // Kitchen staff cannot mark completed (requires orders.manage) -> 403
        $this->withToken($kitchenToken)->withHeaders($headersA)
            ->patchJson("/api/v1/restaurant/orders/{$orderId}/status", ['status' => 'completed'])
            ->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->withToken($this->tokenA)->withHeaders($headersA)
            ->patchJson("/api/v1/restaurant/orders/{$orderId}/status", ['status' => 'completed'])
            ->assertOk()
            ->assertJsonPath('data.status', OrderStatus::COMPLETED->value);

        // Separate pending order can be cancelled by guest cleanly
        $checkoutB = $this->postJson('/api/v1/public/orders', [
            'qr_token' => $tableQr->token,
            'customer_name' => 'Guest Cancel',
            'customer_phone' => '+213550202020',
            'items' => [['product_uuid' => $lamb->uuid, 'quantity' => 1]],
        ])->assertCreated();

        $this->postJson('/api/v1/public/orders/track/'.$checkoutB->json('data.tracking_token').'/cancel', ['reason' => 'Changed plans'])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');
    }

    public function test_adversarial_security_tampering_cross_tenant_and_rate_limit(): void
    {
        $headersB = ['X-Restaurant-Id' => (string) $this->restB->id];
        $tableQrA = QrCode::withoutGlobalScopes()->where('restaurant_id', $this->restA->id)->where('qr_type', 'table')->firstOrFail();
        $lambA = Product::withoutGlobalScopes()->where('restaurant_id', $this->restA->id)->where('sku', 'DEY-GRL-01')->firstOrFail();
        $starterA = Product::withoutGlobalScopes()->where('restaurant_id', $this->restA->id)->where('sku', 'DEY-STR-01')->firstOrFail();

        // Create a foreign product in Restaurant B
        $catB = Category::factory()->create(['restaurant_id' => $this->restB->id]);
        $prodB = Product::factory()->create(['restaurant_id' => $this->restB->id, 'category_id' => $catB->id]);

        // 1. Price, total, restaurant_id, and table_id tampering rejected with 422
        $this->postJson('/api/v1/public/orders', [
            'qr_token' => $tableQrA->token,
            'restaurant_id' => $this->restB->id,
            'total_minor' => 1,
            'customer_name' => 'Tamper Attacker',
            'customer_phone' => '+213555000111',
            'items' => [['product_uuid' => $lambA->uuid, 'quantity' => 1]],
        ])->assertStatus(422);

        $this->postJson('/api/v1/public/orders', [
            'qr_token' => $tableQrA->token,
            'customer_name' => 'Line Price Tamper',
            'customer_phone' => '+213555000111',
            'items' => [['product_uuid' => $lambA->uuid, 'quantity' => 1, 'unit_price_minor' => 10]],
        ])->assertStatus(422);

        // 2. Foreign product UUID from Restaurant B in Restaurant A QR checkout rejected
        $this->postJson('/api/v1/public/orders', [
            'qr_token' => $tableQrA->token,
            'customer_name' => 'Cross Tenant Product',
            'customer_phone' => '+213555000111',
            'items' => [['product_uuid' => $prodB->uuid, 'quantity' => 1]],
        ])->assertStatus(422);

        // 3. Variation/extra mismatch (assigning lambA's extra onto starterA) rejected
        $lambExtra = ProductExtra::withoutGlobalScopes()->where('product_id', $lambA->id)->firstOrFail();
        $this->postJson('/api/v1/public/orders', [
            'qr_token' => $tableQrA->token,
            'customer_name' => 'Extra Mismatch',
            'customer_phone' => '+213555000111',
            'items' => [
                [
                    'product_uuid' => $starterA->uuid,
                    'quantity' => 1,
                    'extras' => [['extra_id' => $lambExtra->id, 'quantity' => 1]],
                ],
            ],
        ])->assertStatus(422);

        // 4. Dine-in without table QR rejected
        $this->postJson('/api/v1/public/orders', [
            'restaurant_slug' => $this->restA->slug,
            'order_type' => 'dine_in',
            'customer_name' => 'Spoof Dine-In',
            'customer_phone' => '+213555000111',
            'items' => [['product_uuid' => $starterA->uuid, 'quantity' => 1]],
        ])->assertStatus(422);

        // 5. Place legitimate order in RestA, confirm RestB cannot view or mutate it
        $legit = $this->postJson('/api/v1/public/orders', [
            'qr_token' => $tableQrA->token,
            'customer_name' => 'Legit Diner',
            'customer_phone' => '+213550999888',
            'items' => [['product_uuid' => $starterA->uuid, 'quantity' => 1]],
        ])->assertCreated();

        $orderA = Order::withoutGlobalScopes()->where('tracking_token', $legit->json('data.tracking_token'))->firstOrFail();

        $this->withToken($this->tokenB)->withHeaders($headersB)
            ->getJson("/api/v1/restaurant/orders/{$orderA->id}")
            ->assertNotFound();

        $this->withToken($this->tokenB)->withHeaders($headersB)
            ->patchJson("/api/v1/restaurant/orders/{$orderA->id}/status", ['status' => 'cancelled'])
            ->assertNotFound();

        // 6. Guessing tracking tokens rejected cleanly
        $this->getJson('/api/v1/public/orders/track/'.str_repeat('0', 64))->assertNotFound();

        // 7. Suspended restaurant rejects new orders
        $this->restA->update(['status' => RestaurantStatus::SUSPENDED]);
        $this->postJson('/api/v1/public/orders', [
            'qr_token' => $tableQrA->token,
            'customer_name' => 'After Suspend',
            'customer_phone' => '+213550999888',
            'items' => [['product_uuid' => $starterA->uuid, 'quantity' => 1]],
        ])->assertStatus(422);
        $this->restA->update(['status' => RestaurantStatus::ACTIVE]);

        // 8. Public order throttle enforces 429 after 30 requests/minute
        RateLimiter::clear(md5('public-order'.'127.0.0.1'));
        for ($i = 0; $i < 31; $i++) {
            $resp = $this->postJson('/api/v1/public/orders/preview-totals', [
                'qr_token' => $tableQrA->token,
                'items' => [['product_uuid' => $starterA->uuid, 'quantity' => 1]],
            ]);
            if ($resp->status() === 429) {
                $this->assertSame(429, $resp->status());

                return;
            }
        }
        $this->fail('Expected rate limiter 429 was not triggered on /api/v1/public/orders/preview-totals.');
    }
}
