<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Restaurant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Product3dModelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function makeValidGlbBinary(): string
    {
        $json = '{"asset":{"version":"2.0"}}';
        $pad = (4 - (strlen($json) % 4)) % 4;
        $jsonPadded = $json.str_repeat(' ', $pad);
        $totalLength = 12 + 8 + strlen($jsonPadded);

        return pack('VVV', 0x46546C67, 2, $totalLength)
            .pack('VV', strlen($jsonPadded), 0x4E4F534A)
            .$jsonPadded;
    }

    public function test_owner_can_upload_preview_and_delete_valid_glb_3d_model(): void
    {
        Storage::fake('public');

        $rest = Restaurant::query()->where('slug', 'dar-el-yasmine')->firstOrFail();
        $owner = User::query()->where('email', 'owner@elyasmine.local')->firstOrFail();
        $product = Product::withoutGlobalScopes()->where('restaurant_id', $rest->id)->firstOrFail();

        $token = $this->postJson('/api/v1/auth/login', [
            'email' => $owner->email,
            'password' => 'OwnerStrong!2026#',
            'client_app' => 'web',
        ])->assertOk()->json('token');

        $glb = UploadedFile::fake()->createWithContent(
            'dish.glb',
            $this->makeValidGlbBinary(),
            'model/gltf-binary'
        );

        $res = $this->withToken($token)
            ->withHeader('X-Restaurant-Id', (string) $rest->id)
            ->post('/api/v1/restaurant/products/'.$product->id.'/model-3d', [
                'file' => $glb,
                'auto_rotate' => true,
            ], ['Accept' => 'application/json']);

        $res->assertCreated();
        $storedPath = (string) $res->json('data.model_3d_path');
        $this->assertStringStartsWith('tenants/'.$rest->id.'/models/', $storedPath);
        Storage::disk('public')->assertExists($storedPath);

        $publicMenu = $this->getJson('/api/v1/public/menus/dar-el-yasmine')->assertOk();
        $matched = collect($publicMenu->json('data.categories'))
            ->flatMap(fn (array $cat) => $cat['products'] ?? [])
            ->firstWhere('uuid', $product->uuid);

        $this->assertNotNull($matched);
        $this->assertSame($storedPath, $matched['model_3d_path']);

        $this->withToken($token)
            ->withHeader('X-Restaurant-Id', (string) $rest->id)
            ->deleteJson('/api/v1/restaurant/products/'.$product->id.'/model-3d')
            ->assertOk()
            ->assertJsonPath('data.model_3d_path', null);

        Storage::disk('public')->assertMissing($storedPath);
    }

    public function test_rejects_invalid_3d_payloads_xss_and_cross_tenant_modification(): void
    {
        Storage::fake('public');

        $darRest = Restaurant::query()->where('slug', 'dar-el-yasmine')->firstOrFail();
        $darOwner = User::query()->where('email', 'owner@elyasmine.local')->firstOrFail();
        $darProduct = Product::withoutGlobalScopes()->where('restaurant_id', $darRest->id)->firstOrFail();

        $jumellesRest = Restaurant::query()->where('slug', 'les-jumelles')->firstOrFail();
        $jumellesProduct = Product::withoutGlobalScopes()->where('restaurant_id', $jumellesRest->id)->firstOrFail();

        $token = $this->postJson('/api/v1/auth/login', [
            'email' => $darOwner->email,
            'password' => 'OwnerStrong!2026#',
            'client_app' => 'web',
        ])->assertOk()->json('token');

        $fakeGlb = UploadedFile::fake()->createWithContent('shell.glb', '<?php echo 1; ?>', 'model/gltf-binary');
        $this->withToken($token)
            ->withHeader('X-Restaurant-Id', (string) $darRest->id)
            ->post('/api/v1/restaurant/products/'.$darProduct->id.'/model-3d', [
                'file' => $fakeGlb,
            ], ['Accept' => 'application/json'])
            ->assertUnprocessable();

        $xssGltf = UploadedFile::fake()->createWithContent(
            'evil.gltf',
            '{"asset":{"version":"2.0"},"extras":{"note":"<script>alert(1)</script>"}}',
            'model/gltf+json'
        );
        $this->withToken($token)
            ->withHeader('X-Restaurant-Id', (string) $darRest->id)
            ->post('/api/v1/restaurant/products/'.$darProduct->id.'/model-3d', [
                'file' => $xssGltf,
            ], ['Accept' => 'application/json'])
            ->assertUnprocessable();

        $validGlb = UploadedFile::fake()->createWithContent(
            'cross.glb',
            $this->makeValidGlbBinary(),
            'model/gltf-binary'
        );
        $crossTenant = $this->withToken($token)
            ->withHeader('X-Restaurant-Id', (string) $darRest->id)
            ->post('/api/v1/restaurant/products/'.$jumellesProduct->id.'/model-3d', [
                'file' => $validGlb,
            ], ['Accept' => 'application/json']);

        $this->assertTrue(in_array($crossTenant->status(), [403, 404], true));
    }

    public function test_seeded_demo_menus_and_demos_endpoint_expose_valid_glb_models(): void
    {
        $menuRes = $this->getJson('/api/v1/public/menus/les-jumelles')->assertOk();
        $menuProducts = collect($menuRes->json('data.categories'))
            ->flatMap(fn (array $cat) => $cat['products'] ?? []);

        $withModel = $menuProducts->filter(fn (array $p) => ! empty($p['model_3d_path']));
        $this->assertNotEmpty($withModel);

        foreach ($withModel as $item) {
            $fullPath = public_path(ltrim((string) $item['model_3d_path'], '/'));
            $this->assertFileExists($fullPath);
            $header = file_get_contents($fullPath, false, null, 0, 4);
            $this->assertSame('glTF', $header);
        }

        $demosRes = $this->getJson('/api/v1/public/demos')->assertOk();
        $demoProducts = collect($demosRes->json('data'))
            ->flatMap(fn (array $r) => $r['categories'] ?? [])
            ->flatMap(fn (array $c) => $c['products'] ?? []);

        $this->assertTrue($demoProducts->contains(fn (array $p) => ! empty($p['model_3d_path'])));
    }
}
