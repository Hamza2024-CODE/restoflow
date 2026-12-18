<?php

namespace Tests\Feature\Phase10;

use App\Models\Restaurant;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Billing\CreatesBillingTestFixtures;
use Tests\TestCase;

class AdvancedAnalyticsAndAppsTest extends TestCase
{
    use CreatesBillingTestFixtures, RefreshDatabase;

    public function test_returns_tenant_scoped_analytics_and_honest_app_download_catalog(): void
    {
        $this->seed(DatabaseSeeder::class);
        $restA = Restaurant::query()->where('slug', 'dar-el-yasmine')->firstOrFail();
        $ownerAToken = $this->loginAs('owner@elyasmine.local', 'OwnerStrong!2026#');
        $kitchenToken = $this->loginAs('kitchen@elyasmine.local', 'KitchenStrong!2026#');

        $this->createPaidOrder($restA, null, 240000, 0, 45600, 0, 'en');

        $analytics = $this->withToken($ownerAToken)
            ->withHeader('X-Restaurant-Id', (string) $restA->id)
            ->getJson('/api/v1/restaurant/analytics/overview?range=30d')
            ->assertOk();

        $this->assertGreaterThanOrEqual(285600, (int) $analytics->json('data.kpis.gross_revenue_minor'));
        $this->assertGreaterThanOrEqual(1, (int) $analytics->json('data.kpis.orders_count'));
        $this->assertCount(24, $analytics->json('data.hourly_distribution'));

        // Kitchen staff without analytics/reporting permission is forbidden
        app('auth')->forgetGuards();
        $this->withToken($kitchenToken)
            ->withHeader('X-Restaurant-Id', (string) $restA->id)
            ->getJson('/api/v1/restaurant/analytics/overview')
            ->assertForbidden();

        // Public apps endpoint exposes honest APK / iOS PWA metadata
        $apps = $this->getJson('/api/v1/public/apps')
            ->assertOk()
            ->assertJsonPath('pwa.ios_install_mode', 'safari_add_to_home_screen');

        $slugs = collect($apps->json('data'))->pluck('slug')->all();
        $this->assertContains('restaurant-manager', $slugs);
        $this->assertContains('kitchen-display', $slugs);

        // Missing binary returns honest 404 rather than empty/fake APK
        $this->getJson('/api/v1/public/apps/restaurant-manager/download')->assertStatus(404);
    }
}
