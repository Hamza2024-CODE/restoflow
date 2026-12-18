<?php

namespace Tests\Feature\Billing;

use App\Models\Restaurant;
use App\Services\CustomerInvoiceService;
use App\Services\PdfDocumentService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvoiceArabicRenderingTest extends TestCase
{
    use CreatesBillingTestFixtures, RefreshDatabase;

    public function test_generates_arabic_rtl_pdf_with_embedded_unicode_arabic_font(): void
    {
        $this->seed(DatabaseSeeder::class);
        $restaurant = Restaurant::query()->where('slug', 'dar-el-yasmine')->firstOrFail();
        $fixture = $this->createPaidOrder($restaurant, null, 250000, 0, 47500, 0, 'ar', 'يوسف بن علي');

        $invoice = app(CustomerInvoiceService::class)->issueFromOrder($fixture['order'], null, ['locale' => 'ar']);
        $pdfService = app(PdfDocumentService::class);
        $rendered = $pdfService->renderCustomerInvoice($invoice, 'a4', 'ar');

        $this->assertStringStartsWith('%PDF-1.', $rendered['binary']);
        $this->assertStringContainsString('/Type /Page', $rendered['binary']);
        // Confirm embedded Arabic-capable font dictionary (XBRiyaz / DejaVuSans) inside the compiled PDF
        $this->assertTrue(
            str_contains($rendered['binary'], 'XBRiyaz') || str_contains($rendered['binary'], 'DejaVuSans'),
            'Expected Arabic-capable TrueType font to be embedded in the PDF.'
        );
        $this->assertGreaterThan(15000, strlen($rendered['binary']));
    }
}
