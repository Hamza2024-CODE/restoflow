<?php

namespace Tests\Feature\Billing;

use App\Models\Restaurant;
use App\Services\CustomerInvoiceService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreditNoteTest extends TestCase
{
    use CreatesBillingTestFixtures, RefreshDatabase;

    public function test_supports_partial_item_and_full_credit_notes_and_blocks_over_crediting(): void
    {
        $this->seed(DatabaseSeeder::class);
        $restaurant = Restaurant::query()->where('slug', 'dar-el-yasmine')->firstOrFail();
        $ownerToken = $this->loginAs('owner@elyasmine.local', 'OwnerStrong!2026#');

        $fixture = $this->createPaidOrder($restaurant, null, 200000, 0, 38000, 0, 'en', 'Nadia', 2);
        $invoice = app(CustomerInvoiceService::class)->issueFromOrder($fixture['order']);
        $item = $invoice->items->firstOrFail();

        // 1. Item-level credit note (1 of 2 units)
        $itemCn = $this->withToken($ownerToken)
            ->withHeader('X-Restaurant-Id', (string) $restaurant->id)
            ->postJson("/api/v1/restaurant/invoices/{$invoice->uuid}/credit-notes", [
                'credit_type' => 'item',
                'reason' => 'One plate returned untouched',
                'items' => [['invoice_item_id' => $item->id, 'quantity' => 1]],
            ])
            ->assertCreated();

        $this->assertSame('issued', $itemCn->json('data.status'));
        $this->assertSame(119000, (int) $itemCn->json('data.total_credited_minor'));
        $this->assertSame('partially_credited', $invoice->fresh()->document_status);

        // 2. Reject duplicate over-quantity credit on same item
        $this->withToken($ownerToken)
            ->withHeader('X-Restaurant-Id', (string) $restaurant->id)
            ->postJson("/api/v1/restaurant/invoices/{$invoice->uuid}/credit-notes", [
                'credit_type' => 'item',
                'reason' => 'Trying to over-credit',
                'items' => [['invoice_item_id' => $item->id, 'quantity' => 2]],
            ])
            ->assertStatus(422);

        // 3. Reject partial credit exceeding remaining balance
        $this->withToken($ownerToken)
            ->withHeader('X-Restaurant-Id', (string) $restaurant->id)
            ->postJson("/api/v1/restaurant/invoices/{$invoice->uuid}/credit-notes", [
                'credit_type' => 'partial',
                'amount_minor' => 200000,
                'reason' => 'Over balance',
            ])
            ->assertStatus(422);

        // 4. Full remaining credit note closes out invoice without altering original total_minor
        $fullCn = $this->withToken($ownerToken)
            ->withHeader('X-Restaurant-Id', (string) $restaurant->id)
            ->postJson("/api/v1/restaurant/invoices/{$invoice->uuid}/credit-notes", [
                'credit_type' => 'full',
                'reason' => 'Remaining balance reversal',
            ])
            ->assertCreated();

        $this->assertSame(119000, (int) $fullCn->json('data.total_credited_minor'));
        $freshInvoice = $invoice->fresh();
        $this->assertSame('fully_credited', $freshInvoice->document_status);
        $this->assertSame(238000, (int) $freshInvoice->total_minor);
        $this->assertSame(238000, (int) $freshInvoice->credited_minor);
    }
}
