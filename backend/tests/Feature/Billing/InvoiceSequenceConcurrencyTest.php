<?php

namespace Tests\Feature\Billing;

use App\Models\Restaurant;
use App\Services\InvoiceSequenceService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvoiceSequenceConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_sequences_are_gap_free_and_isolated_per_restaurant_and_document_type(): void
    {
        $this->seed(DatabaseSeeder::class);
        $restA = Restaurant::query()->where('slug', 'dar-el-yasmine')->firstOrFail();
        $restB = Restaurant::query()->where('slug', 'atlas-coffee-roasters')->firstOrFail();

        $seq = app(InvoiceSequenceService::class);
        $year = now()->format('Y');

        $aNumbers = [];
        for ($i = 0; $i < 15; $i++) {
            $aNumbers[] = $seq->allocateCustomerNumber($restA, 'commercial_invoice')['number'];
        }

        $bFirst = $seq->allocateCustomerNumber($restB, 'commercial_invoice')['number'];
        $aCreditFirst = $seq->allocateCustomerNumber($restA, 'credit_note')['number'];
        $platFirst = $seq->allocatePlatformInvoiceNumber();
        $platSecond = $seq->allocatePlatformInvoiceNumber();

        $this->assertCount(15, array_unique($aNumbers));
        $this->assertSame("INV-{$year}-000001", $aNumbers[0]);
        $this->assertSame("INV-{$year}-000015", $aNumbers[14]);
        $this->assertSame("INV-{$year}-000001", $bFirst);
        $this->assertSame("CN-{$year}-000001", $aCreditFirst);
        $this->assertSame("PLAT-{$year}-000001", $platFirst);
        $this->assertSame("PLAT-{$year}-000002", $platSecond);
    }
}
