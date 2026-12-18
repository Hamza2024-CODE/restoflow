<?php

namespace Tests\Feature\Billing;

use App\Models\Restaurant;
use App\Services\CustomerInvoiceService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvoiceSnapshotTest extends TestCase
{
    use CreatesBillingTestFixtures, RefreshDatabase;

    public function test_historical_invoice_snapshots_remain_unchanged_after_restaurant_profile_edits(): void
    {
        $this->seed(DatabaseSeeder::class);
        $restaurant = Restaurant::query()->where('slug', 'dar-el-yasmine')->firstOrFail();
        $originalName = $restaurant->legal_name ?: $restaurant->name;
        $fixture = $this->createPaidOrder($restaurant, null, 180000, 0, 34200, 0, 'fr', 'Amira Saidi');

        $invoice = app(CustomerInvoiceService::class)->issueFromOrder($fixture['order'], null, ['locale' => 'fr']);

        $restaurant->forceFill([
            'name' => 'Renamed Brand Ltd',
            'legal_name' => 'Renamed Legal SARL',
            'tax_id_number' => 'NEW-NIF-9999',
        ])->save();

        $reloaded = $invoice->fresh();
        $this->assertSame($originalName, $reloaded->restaurant_snapshot['legal_name']);
        $this->assertSame('fr', $reloaded->locale);
        $this->assertSame('Amira Saidi', $reloaded->customer_snapshot['name']);
        $this->assertSame('001122334455', $reloaded->legal_snapshot['statistical_id_nis']);
        $this->assertStringContainsString('facture commerciale', strtolower($reloaded->legal_snapshot['template_notice']));
    }
}
