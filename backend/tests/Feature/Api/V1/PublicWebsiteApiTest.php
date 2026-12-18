<?php

namespace Tests\Feature\Api\V1;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicWebsiteApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_demos_endpoint_returns_database_backed_menu_catalog(): void
    {
        $this->seed(DatabaseSeeder::class);

        $response = $this->getJson('/api/v1/public/demos');

        $response->assertOk()
            ->assertJsonPath('data.0.slug', 'dar-el-yasmine')
            ->assertJsonStructure([
                'data' => [
                    [
                        'id',
                        'uuid',
                        'slug',
                        'name',
                        'categories' => [
                            [
                                'id',
                                'name',
                                'products' => [
                                    ['id', 'uuid', 'name', 'base_price_minor', 'variations', 'extras'],
                                ],
                            ],
                        ],
                    ],
                ],
            ]);
    }

    public function test_public_contact_form_validates_and_persists_inquiry(): void
    {
        $this->postJson('/api/v1/public/contact', [
            'name' => 'A',
            'email' => 'not-an-email',
            'subject' => 'Hi',
            'message' => 'Short',
        ])->assertUnprocessable();

        $res = $this->postJson('/api/v1/public/contact', [
            'name' => 'Riad Meziane',
            'email' => 'riad@bistro-oran.dz',
            'phone' => '+213550123987',
            'restaurant_name' => 'Bistro Oran',
            'subject' => 'Enterprise Multi-Branch Onboarding',
            'message' => 'We would like a live onboarding call for our three restaurant branches.',
        ]);

        $res->assertCreated()
            ->assertJsonStructure(['message', 'inquiry_uuid']);

        $this->assertDatabaseHas('contact_inquiries', [
            'email' => 'riad@bistro-oran.dz',
            'status' => 'new',
        ]);
    }
}
