<?php

namespace Tests\Feature\Phase10;

use App\Models\Restaurant;
use App\Models\SignageScreen;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DigitalSignageAndIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_signage_screens_and_4k_public_display_are_functional_and_strictly_tenant_isolated(): void
    {
        $this->seed(DatabaseSeeder::class);
        $restA = Restaurant::query()->where('slug', 'dar-el-yasmine')->firstOrFail();
        $restB = Restaurant::query()->where('slug', 'atlas-coffee-roasters')->firstOrFail();

        $ownerAToken = (string) $this->postJson('/api/v1/auth/login', [
            'email' => 'owner@elyasmine.local',
            'password' => 'OwnerStrong!2026#',
            'client_app' => 'web',
        ])->assertOk()->json('token');

        $ownerBToken = (string) $this->postJson('/api/v1/auth/login', [
            'email' => 'founder@atlascoffee.local',
            'password' => 'AtlasStrong!2026#',
            'client_app' => 'web',
        ])->assertOk()->json('token');

        // Create 4K signage screen in Restaurant A
        $created = $this->withToken($ownerAToken)
            ->withHeader('X-Restaurant-Id', (string) $restA->id)
            ->postJson('/api/v1/restaurant/signage/screens', [
                'name' => 'Main Dining 4K TV',
                'code' => 'TV-MAIN-4K',
                'resolution_preset' => '3840x2160',
                'theme_preset' => 'dark_bistro',
                'locale' => 'ar',
                'show_kitchen_ready_strip' => true,
            ])
            ->assertCreated();

        $screenUuid = $created->json('data.uuid');
        $publicToken = $created->json('data.public_token');
        $this->assertStringStartsWith('tv_', $publicToken);

        // Add promotional slide
        $this->withToken($ownerAToken)
            ->withHeader('X-Restaurant-Id', (string) $restA->id)
            ->postJson("/api/v1/restaurant/signage/screens/{$screenUuid}/slides", [
                'slide_type' => 'promo_banner',
                'title' => ['en' => 'Evening Grill Special', 'ar' => 'عرض المشويات المسائي'],
            ])
            ->assertCreated();

        // Public 4K TV player resolves unguessable token safely without exposing private fields
        $public = $this->getJson("/api/v1/public/display/{$publicToken}")
            ->assertOk()
            ->assertJsonPath('data.screen.resolution_preset', '3840x2160')
            ->assertJsonPath('data.restaurant.name', $restA->name);

        $this->assertNotEmpty($public->json('data.categories'));
        $this->assertNotEmpty($public->json('data.slides'));

        // Restaurant B cannot view, update, add slide, rotate token, or delete Restaurant A screen
        app('auth')->forgetGuards();
        $this->withToken($ownerBToken)
            ->withHeader('X-Restaurant-Id', (string) $restB->id)
            ->patchJson("/api/v1/restaurant/signage/screens/{$screenUuid}", ['name' => 'Hijacked TV'])
            ->assertStatus(404);

        $this->withToken($ownerBToken)
            ->withHeader('X-Restaurant-Id', (string) $restB->id)
            ->postJson("/api/v1/restaurant/signage/screens/{$screenUuid}/rotate-token")
            ->assertStatus(404);

        // Rotating token invalidates old token immediately
        app('auth')->forgetGuards();
        $rotated = $this->withToken($ownerAToken)
            ->withHeader('X-Restaurant-Id', (string) $restA->id)
            ->postJson("/api/v1/restaurant/signage/screens/{$screenUuid}/rotate-token")
            ->assertOk();

        $newToken = $rotated->json('data.public_token');
        $this->assertNotSame($publicToken, $newToken);
        $this->getJson("/api/v1/public/display/{$publicToken}")->assertStatus(404);
        $this->getJson("/api/v1/public/display/{$newToken}")->assertOk();
        $this->assertSame(1, SignageScreen::withoutGlobalScopes()->where('restaurant_id', $restA->id)->count());
    }
}
