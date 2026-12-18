<?php

namespace Tests\Feature\Api\V1;

use App\Models\Category;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Phase3ApiContractTest extends TestCase
{
    use RefreshDatabase;

    private string $token;

    private Restaurant $restaurant;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->seed(DatabaseSeeder::class);
        $this->restaurant = Restaurant::query()->where('slug', 'dar-el-yasmine')->firstOrFail();
        $owner = User::query()->where('email', 'owner@elyasmine.local')->firstOrFail();
        $this->token = $owner->createToken('api-contract', ["tenant:{$this->restaurant->id}"])->plainTextToken;
    }

    public function test_api_v1_catalog_variations_extras_images_discounts_and_validation_contracts(): void
    {
        $headers = ['X-Restaurant-Id' => (string) $this->restaurant->id];

        // 422 on missing required fields & malformed values
        $this->withToken($this->token)->withHeaders($headers)
            ->postJson('/api/v1/restaurant/products', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['category_id', 'name', 'base_price_minor']);

        // 200 with clamped pagination bounds (per_page=99999 -> clamped to 100)
        $this->withToken($this->token)->withHeaders($headers)
            ->getJson('/api/v1/restaurant/products?per_page=99999')
            ->assertOk()
            ->assertJsonPath('per_page', 100);

        $category = Category::withoutGlobalScopes()->where('restaurant_id', $this->restaurant->id)->firstOrFail();
        $product = Product::withoutGlobalScopes()->where('restaurant_id', $this->restaurant->id)->firstOrFail();

        // Image upload + primary toggle + delete
        $img1 = $this->withToken($this->token)->withHeaders($headers)
            ->post("/api/v1/restaurant/products/{$product->id}/images", [
                'file' => UploadedFile::fake()->image('one.jpg', 120, 120),
            ], ['Accept' => 'application/json'])->assertCreated()->json('data.id');

        $img2 = $this->withToken($this->token)->withHeaders($headers)
            ->post("/api/v1/restaurant/products/{$product->id}/images", [
                'file' => UploadedFile::fake()->image('two.png', 120, 120),
            ], ['Accept' => 'application/json'])->assertCreated()->json('data.id');

        $this->withToken($this->token)->withHeaders($headers)
            ->patchJson("/api/v1/restaurant/products/{$product->id}/images/{$img2}/primary")
            ->assertOk()
            ->assertJsonPath('data.is_primary', true);

        $this->withToken($this->token)->withHeaders($headers)
            ->deleteJson("/api/v1/restaurant/products/{$product->id}/images/{$img1}")
            ->assertOk();

        // Variation create -> update -> delete
        $varId = $this->withToken($this->token)->withHeaders($headers)
            ->postJson("/api/v1/restaurant/products/{$product->id}/variations", [
                'name' => ['en' => 'Regular'],
                'price_minor' => 110000,
            ])->assertCreated()->json('data.id');

        $this->withToken($this->token)->withHeaders($headers)
            ->patchJson("/api/v1/restaurant/products/{$product->id}/variations/{$varId}", [
                'price_minor' => 125000,
            ])->assertOk()
            ->assertJsonPath('data.price_minor', 125000);

        $this->withToken($this->token)->withHeaders($headers)
            ->deleteJson("/api/v1/restaurant/products/{$product->id}/variations/{$varId}")
            ->assertOk();

        // Extra create -> update -> delete
        $extraId = $this->withToken($this->token)->withHeaders($headers)
            ->postJson("/api/v1/restaurant/products/{$product->id}/extras", [
                'name' => ['en' => 'Garlic Butter'],
                'price_minor' => 15000,
            ])->assertCreated()->json('data.id');

        $this->withToken($this->token)->withHeaders($headers)
            ->patchJson("/api/v1/restaurant/products/{$product->id}/extras/{$extraId}", [
                'price_minor' => 20000,
            ])->assertOk()
            ->assertJsonPath('data.price_minor', 20000);

        $this->withToken($this->token)->withHeaders($headers)
            ->deleteJson("/api/v1/restaurant/products/{$product->id}/extras/{$extraId}")
            ->assertOk();

        // Duplicate discount coupon code -> 422
        $this->withToken($this->token)->withHeaders($headers)
            ->postJson('/api/v1/restaurant/discounts', [
                'code' => 'SUMMER15',
                'name' => ['en' => 'Summer 15'],
                'discount_type' => 'percentage_bps',
                'value' => 1500,
            ])->assertCreated();

        $this->withToken($this->token)->withHeaders($headers)
            ->postJson('/api/v1/restaurant/discounts', [
                'code' => 'SUMMER15',
                'name' => ['en' => 'Duplicate'],
                'discount_type' => 'percentage_bps',
                'value' => 1500,
            ])->assertUnprocessable();

        // Non-existent resource -> 404
        $this->withToken($this->token)->withHeaders($headers)
            ->getJson('/api/v1/restaurant/products/999999')
            ->assertNotFound();
    }

    public function test_login_endpoint_enforces_rate_limiting_429(): void
    {
        for ($i = 0; $i < 6; $i++) {
            $this->postJson('/api/v1/auth/login', [
                'email' => 'ratelimit@test.local',
                'password' => 'wrong',
            ])->assertUnprocessable();
        }

        $this->postJson('/api/v1/auth/login', [
            'email' => 'ratelimit@test.local',
            'password' => 'wrong',
        ])->assertStatus(429);
    }
}
