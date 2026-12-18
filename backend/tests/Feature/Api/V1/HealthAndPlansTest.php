<?php

namespace Tests\Feature\Api\V1;

use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HealthAndPlansTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_health_endpoint_respects_locale_and_rtl(): void
    {
        $response = $this->getJson('/api/v1/health?lang=ar');

        $response->assertOk()
            ->assertHeader('Content-Language', 'ar')
            ->assertJson([
                'status' => 'ok',
                'api_version' => 'v1',
                'locale' => 'ar',
                'direction' => 'rtl',
            ]);
    }

    public function test_public_plans_endpoint_returns_seeded_plans(): void
    {
        $this->seed(PlanSeeder::class);

        $response = $this->withHeader('X-Locale', 'fr')
            ->getJson('/api/v1/public/plans');

        $response->assertOk()
            ->assertHeader('Content-Language', 'fr')
            ->assertJsonCount(4, 'data')
            ->assertJsonPath('data.0.code', 'free_trial')
            ->assertJsonPath('data.2.code', 'professional');
    }
}
