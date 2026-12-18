<?php

namespace Tests\Feature\Billing;

use App\Models\Restaurant;
use App\Services\CustomerInvoiceService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class InvoiceImmutabilityTest extends TestCase
{
    use CreatesBillingTestFixtures, RefreshDatabase;

    public function test_issued_invoice_and_items_reject_mutations_and_deletions(): void
    {
        $this->seed(DatabaseSeeder::class);
        $restaurant = Restaurant::query()->where('slug', 'dar-el-yasmine')->firstOrFail();
        $fixture = $this->createPaidOrder($restaurant);

        $invoice = app(CustomerInvoiceService::class)->issueFromOrder($fixture['order']);

        $this->expectException(LogicException::class);
        $invoice->update(['total_minor' => 999999]);
    }

    public function test_issued_invoice_cannot_be_deleted_and_no_http_mutation_routes_exist(): void
    {
        $this->seed(DatabaseSeeder::class);
        $restaurant = Restaurant::query()->where('slug', 'dar-el-yasmine')->firstOrFail();
        $token = $this->loginAs('owner@elyasmine.local', 'OwnerStrong!2026#');
        $fixture = $this->createPaidOrder($restaurant);
        $invoice = app(CustomerInvoiceService::class)->issueFromOrder($fixture['order']);

        $this->withToken($token)
            ->withHeader('X-Restaurant-Id', (string) $restaurant->id)
            ->putJson("/api/v1/restaurant/invoices/{$invoice->uuid}", ['total_minor' => 1])
            ->assertStatus(405);

        $this->withToken($token)
            ->withHeader('X-Restaurant-Id', (string) $restaurant->id)
            ->deleteJson("/api/v1/restaurant/invoices/{$invoice->uuid}")
            ->assertStatus(405);

        $this->expectException(LogicException::class);
        $invoice->delete();
    }

    public function test_issued_invoice_item_cannot_be_edited_or_deleted(): void
    {
        $this->seed(DatabaseSeeder::class);
        $restaurant = Restaurant::query()->where('slug', 'dar-el-yasmine')->firstOrFail();
        $fixture = $this->createPaidOrder($restaurant);
        $invoice = app(CustomerInvoiceService::class)->issueFromOrder($fixture['order']);
        $item = $invoice->items->firstOrFail();

        try {
            $item->update(['unit_price_minor' => 1]);
            $this->fail('Expected LogicException when modifying invoice line item.');
        } catch (LogicException) {
            $this->assertTrue(true);
        }

        $this->expectException(LogicException::class);
        $item->delete();
    }
}
