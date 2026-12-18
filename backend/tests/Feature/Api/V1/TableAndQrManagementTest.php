<?php

namespace Tests\Feature\Api\V1;

use App\Enums\MembershipStatus;
use App\Models\Menu;
use App\Models\QrCode;
use App\Models\Restaurant;
use App\Models\RestaurantMembership;
use App\Models\RestaurantTable;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TableAndQrManagementTest extends TestCase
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
        $ownerB = User::factory()->create(['email' => 'owner.b@qrtest.local']);
        $this->restB = Restaurant::factory()->create(['slug' => 'qr-isolated-b']);
        RestaurantMembership::create([
            'restaurant_id' => $this->restB->id,
            'user_id' => $ownerB->id,
            'role_id' => $ownerRole->id,
            'status' => MembershipStatus::ACTIVE,
        ]);

        $this->app['auth']->forgetGuards();
        $this->tokenB = $this->postJson('/api/v1/auth/login', [
            'email' => 'owner.b@qrtest.local',
            'password' => 'StrongPass!2026',
            'client_app' => 'web',
        ])->assertOk()->json('token');
        $this->app['auth']->forgetGuards();
    }

    public function test_table_crud_occupancy_quota_and_cascade_qr_revocation(): void
    {
        $headersA = ['X-Restaurant-Id' => (string) $this->restA->id];

        $this->withToken($this->tokenA)->withHeaders($headersA)
            ->getJson('/api/v1/restaurant/tables')
            ->assertOk()
            ->assertJsonStructure(['data', 'zones', 'quotas' => ['limits', 'usage']]);

        $created = $this->withToken($this->tokenA)->withHeaders($headersA)
            ->postJson('/api/v1/restaurant/tables', [
                'code' => 't-99',
                'zone' => 'Rooftop',
                'name' => ['en' => 'Rooftop 99', 'fr' => 'Toit 99', 'ar' => 'السطح 99'],
                'capacity' => 6,
                'status' => 'available',
            ])
            ->assertCreated()
            ->assertJsonPath('data.code', 'T-99');

        $tableId = $created->json('data.id');

        // Duplicate table code in same restaurant rejected
        $this->withToken($this->tokenA)->withHeaders($headersA)
            ->postJson('/api/v1/restaurant/tables', [
                'code' => 'T-99',
                'name' => ['en' => 'Duplicate'],
            ])
            ->assertStatus(422);

        $this->withToken($this->tokenA)->withHeaders($headersA)
            ->patchJson("/api/v1/restaurant/tables/{$tableId}", [
                'status' => 'occupied',
                'capacity' => 8,
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'occupied')
            ->assertJsonPath('data.capacity', 8);

        $qrRes = $this->withToken($this->tokenA)->withHeaders($headersA)
            ->postJson('/api/v1/restaurant/qr-codes', [
                'qr_type' => 'table',
                'label' => 'Rooftop 99 QR',
                'table_id' => $tableId,
            ])
            ->assertCreated();
        $qrToken = $qrRes->json('data.token');

        // Deleting table automatically revokes its active QR codes
        $this->withToken($this->tokenA)->withHeaders($headersA)
            ->deleteJson("/api/v1/restaurant/tables/{$tableId}")
            ->assertOk();

        $this->getJson("/api/v1/public/qr/{$qrToken}")->assertNotFound();

        // restB free_trial fallback has max_tables = 8; creating 9th triggers 422 quota
        $this->app['auth']->forgetGuards();
        $headersB = ['X-Restaurant-Id' => (string) $this->restB->id];
        for ($i = 1; $i <= 8; $i++) {
            $this->withToken($this->tokenB)->withHeaders($headersB)
                ->postJson('/api/v1/restaurant/tables', [
                    'code' => "B-{$i}",
                    'name' => ['en' => "Table {$i}"],
                ])->assertCreated();
        }
        $this->withToken($this->tokenB)->withHeaders($headersB)
            ->postJson('/api/v1/restaurant/tables', [
                'code' => 'B-9',
                'name' => ['en' => 'Exceed Quota'],
            ])->assertStatus(422);
    }

    public function test_qr_generation_svg_png_downloads_regeneration_revocation_and_telemetry(): void
    {
        $headersA = ['X-Restaurant-Id' => (string) $this->restA->id];
        $table = RestaurantTable::withoutGlobalScopes()->where('restaurant_id', $this->restA->id)->firstOrFail();
        $menu = Menu::withoutGlobalScopes()->where('restaurant_id', $this->restA->id)->where('status', 'published')->firstOrFail();

        $res = $this->withToken($this->tokenA)->withHeaders($headersA)
            ->postJson('/api/v1/restaurant/qr-codes', [
                'qr_type' => 'table',
                'label' => 'VIP Olive Corner',
                'table_id' => $table->id,
                'menu_id' => $menu->id,
            ])
            ->assertCreated();

        $qrId = $res->json('data.id');
        $oldToken = $res->json('data.token');
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $oldToken);
        $this->assertStringContainsString('<svg', $res->json('data.svg_preview'));
        $this->assertNotNull($res->json('data.table.capacity'));
        $this->assertNotNull($res->json('data.menu.published_config'));

        // Public resolution logs scan and strips internal restaurant/table numeric IDs
        $public = $this->getJson("/api/v1/public/qr/{$oldToken}")
            ->assertOk()
            ->assertJsonPath('data.qr.table.code', $table->code);

        $this->assertArrayNotHasKey('id', $public->json('data.qr.table'));
        $this->assertArrayNotHasKey('restaurant_id', $public->json('data.qr'));
        $this->assertDatabaseHas('qr_scan_logs', ['qr_code_id' => $qrId, 'table_id' => $table->id]);

        // SSR route works cleanly without leaking errors
        $this->get("/q/{$oldToken}")->assertOk()->assertSee('og:title', false);

        // Download SVG & PNG
        $svgDl = $this->withToken($this->tokenA)->withHeaders($headersA)
            ->get("/api/v1/restaurant/qr-codes/{$qrId}/download?format=svg")
            ->assertOk();
        $this->assertStringContainsString('image/svg+xml', (string) $svgDl->headers->get('content-type'));

        $pngDl = $this->withToken($this->tokenA)->withHeaders($headersA)
            ->get("/api/v1/restaurant/qr-codes/{$qrId}/download?format=png")
            ->assertOk();
        $this->assertSame('image/png', $pngDl->headers->get('content-type'));
        $this->assertStringStartsWith("\x89PNG\r\n\x1a\n", $pngDl->getContent());

        // Regenerate rotates token and immediately invalidates oldToken
        $regen = $this->withToken($this->tokenA)->withHeaders($headersA)
            ->postJson("/api/v1/restaurant/qr-codes/{$qrId}/regenerate")
            ->assertOk();
        $newToken = $regen->json('data.token');
        $this->assertNotSame($oldToken, $newToken);

        $this->getJson("/api/v1/public/qr/{$oldToken}")->assertNotFound();
        $this->get("/q/{$oldToken}")->assertNotFound();
        $this->getJson("/api/v1/public/qr/{$newToken}")->assertOk();

        // Revoke blocks access cleanly
        $this->withToken($this->tokenA)->withHeaders($headersA)
            ->postJson("/api/v1/restaurant/qr-codes/{$qrId}/revoke")
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->getJson("/api/v1/public/qr/{$newToken}")->assertNotFound();
    }

    public function test_multi_tenant_isolation_and_rbac_on_tables_and_qr_codes(): void
    {
        $headersA = ['X-Restaurant-Id' => (string) $this->restA->id];
        $headersB = ['X-Restaurant-Id' => (string) $this->restB->id];

        $tableA = RestaurantTable::withoutGlobalScopes()->where('restaurant_id', $this->restA->id)->firstOrFail();
        $qrA = QrCode::withoutGlobalScopes()->where('restaurant_id', $this->restA->id)->firstOrFail();
        $menuA = Menu::withoutGlobalScopes()->where('restaurant_id', $this->restA->id)->firstOrFail();

        // restB cannot read/update/delete restA table or QR
        $this->withToken($this->tokenB)->withHeaders($headersB)->patchJson("/api/v1/restaurant/tables/{$tableA->id}", ['status' => 'disabled'])->assertNotFound();
        $this->withToken($this->tokenB)->withHeaders($headersB)->deleteJson("/api/v1/restaurant/tables/{$tableA->id}")->assertNotFound();
        $this->withToken($this->tokenB)->withHeaders($headersB)->postJson("/api/v1/restaurant/qr-codes/{$qrA->id}/revoke")->assertNotFound();
        $this->withToken($this->tokenB)->withHeaders($headersB)->get("/api/v1/restaurant/qr-codes/{$qrA->id}/download?format=svg")->assertNotFound();

        // restB cannot create a QR linking to restA's table_id or menu_id
        $this->withToken($this->tokenB)->withHeaders($headersB)->postJson('/api/v1/restaurant/qr-codes', [
            'qr_type' => 'table',
            'label' => 'Cross Tenant Spoof',
            'table_id' => $tableA->id,
        ])->assertStatus(422);

        $this->withToken($this->tokenB)->withHeaders($headersB)->postJson('/api/v1/restaurant/qr-codes', [
            'qr_type' => 'restaurant',
            'label' => 'Menu Spoof',
            'menu_id' => $menuA->id,
        ])->assertStatus(422);

        // kitchen_staff without tables.manage or qr.manage rejected (403)
        $this->app['auth']->forgetGuards();
        $kitchenToken = $this->postJson('/api/v1/auth/login', [
            'email' => 'kitchen@elyasmine.local',
            'password' => 'KitchenStrong!2026#',
            'client_app' => 'web',
        ])->assertOk()->json('token');
        $this->app['auth']->forgetGuards();

        $this->withToken($kitchenToken)->withHeaders($headersA)->postJson('/api/v1/restaurant/tables', [
            'code' => 'K-1',
            'name' => ['en' => 'Kitchen Table'],
        ])->assertForbidden();

        $this->withToken($kitchenToken)->withHeaders($headersA)->postJson('/api/v1/restaurant/qr-codes', [
            'qr_type' => 'restaurant',
            'label' => 'Forbidden QR',
        ])->assertForbidden();
    }
}
