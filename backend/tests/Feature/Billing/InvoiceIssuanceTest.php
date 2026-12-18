<?php

namespace Tests\Feature\Billing;

use App\Enums\OrderStatus;
use App\Models\Invoice;
use App\Models\Restaurant;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvoiceIssuanceTest extends TestCase
{
    use CreatesBillingTestFixtures, RefreshDatabase;

    public function test_owner_issues_sequential_invoice_from_paid_order_and_second_call_is_idempotent(): void
    {
        $this->seed(DatabaseSeeder::class);
        $restaurant = Restaurant::query()->where('slug', 'dar-el-yasmine')->firstOrFail();
        $token = $this->loginAs('owner@elyasmine.local', 'OwnerStrong!2026#');

        $fixture1 = $this->createPaidOrder($restaurant, null, 200000, 0, 38000, 0, 'en');
        $fixture2 = $this->createPaidOrder($restaurant, null, 150000, 0, 28500, 0, 'fr');

        $resp1 = $this->withToken($token)
            ->withHeader('X-Restaurant-Id', (string) $restaurant->id)
            ->postJson('/api/v1/restaurant/invoices/issue', [
                'order_uuid' => $fixture1['order']->uuid,
                'invoice_type' => 'commercial_invoice',
                'format_template' => 'a4',
                'locale' => 'en',
            ])
            ->assertCreated();

        $year = now()->format('Y');
        $resp1->assertJsonPath('data.invoice_number', "INV-{$year}-000001")
            ->assertJsonPath('data.total_minor', 238000)
            ->assertJsonPath('data.paid_minor', 238000)
            ->assertJsonPath('data.document_status', 'issued')
            ->assertJsonPath('data.is_immutable', true);

        // Re-issuing the same order returns the existing immutable invoice rather than duplicating sequence numbers
        $replay = $this->withToken($token)
            ->withHeader('X-Restaurant-Id', (string) $restaurant->id)
            ->postJson('/api/v1/restaurant/invoices/issue', [
                'order_uuid' => $fixture1['order']->uuid,
            ])
            ->assertCreated();

        $this->assertSame($resp1->json('data.invoice_number'), $replay->json('data.invoice_number'));

        $resp2 = $this->withToken($token)
            ->withHeader('X-Restaurant-Id', (string) $restaurant->id)
            ->postJson('/api/v1/restaurant/invoices/issue', [
                'order_uuid' => $fixture2['order']->uuid,
            ])
            ->assertCreated();

        $resp2->assertJsonPath('data.invoice_number', "INV-{$year}-000002");
        $this->assertSame(2, Invoice::withoutGlobalScopes()->where('restaurant_id', $restaurant->id)->count());
    }

    public function test_cancelled_order_cannot_be_invoiced(): void
    {
        $this->seed(DatabaseSeeder::class);
        $restaurant = Restaurant::query()->where('slug', 'dar-el-yasmine')->firstOrFail();
        $token = $this->loginAs('owner@elyasmine.local', 'OwnerStrong!2026#');

        $fixture = $this->createPaidOrder($restaurant);
        $fixture['order']->forceFill(['status' => OrderStatus::CANCELLED])->save();

        $this->withToken($token)
            ->withHeader('X-Restaurant-Id', (string) $restaurant->id)
            ->postJson('/api/v1/restaurant/invoices/issue', [
                'order_uuid' => $fixture['order']->uuid,
            ])
            ->assertStatus(422);
    }
}
