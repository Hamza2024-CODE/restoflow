<?php

namespace Tests\Feature\Billing;

use App\Models\Plan;
use App\Models\Restaurant;
use App\Services\CreditNoteService;
use App\Services\CustomerInvoiceService;
use App\Services\PdfDocumentService;
use App\Services\SubscriptionBillingService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvoicePdfGenerationTest extends TestCase
{
    use CreatesBillingTestFixtures, RefreshDatabase;

    public function test_generates_a4_80mm_58mm_credit_note_and_platform_invoice_pdfs(): void
    {
        $this->seed(DatabaseSeeder::class);
        $restaurant = Restaurant::query()->where('slug', 'dar-el-yasmine')->firstOrFail();
        $owner = $restaurant->memberships()->with('user')->firstOrFail()->user;

        $fixture = $this->createPaidOrder($restaurant, $owner, 220000, 0, 41800, 0, 'en');
        $invoice = app(CustomerInvoiceService::class)->issueFromOrder($fixture['order'], $owner, ['locale' => 'en']);
        $pdfService = app(PdfDocumentService::class);

        foreach (['a4', 'thermal_80mm', 'thermal_58mm'] as $format) {
            $rendered = $pdfService->renderCustomerInvoice($invoice->fresh(), $format, 'en');
            $this->assertStringStartsWith('%PDF-1.', $rendered['binary']);
            $this->assertGreaterThan(5000, strlen($rendered['binary']));
            $this->assertSame(64, strlen($rendered['sha256']));
            $this->assertSame('application/pdf', $rendered['mime']);
        }

        $creditNote = app(CreditNoteService::class)->issue($invoice->fresh(), [
            'credit_type' => 'partial',
            'amount_minor' => 50000,
            'reason' => 'Damaged dish compensation',
        ], $owner);

        $cnPdf = $pdfService->renderCreditNote($creditNote, 'fr');
        $this->assertStringStartsWith('%PDF-1.', $cnPdf['binary']);
        $this->assertGreaterThan(5000, strlen($cnPdf['binary']));

        $plan = Plan::query()->where('code', 'professional')->firstOrFail();
        $subResult = app(SubscriptionBillingService::class)->subscribe($restaurant, $plan, 'monthly', 'sandbox_test', $owner);
        $platPdf = $pdfService->renderPlatformInvoice($subResult['platform_invoice'], 'en');
        $this->assertStringStartsWith('%PDF-1.', $platPdf['binary']);
        $this->assertGreaterThan(5000, strlen($platPdf['binary']));
    }
}
