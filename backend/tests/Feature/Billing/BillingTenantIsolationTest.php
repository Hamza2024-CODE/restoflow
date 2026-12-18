<?php

namespace Tests\Feature\Billing;

use App\Models\Plan;
use App\Models\Restaurant;
use App\Services\CreditNoteService;
use App\Services\CustomerInvoiceService;
use App\Services\SubscriptionBillingService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BillingTenantIsolationTest extends TestCase
{
    use CreatesBillingTestFixtures, RefreshDatabase;

    public function test_restaurant_b_cannot_read_pdf_credit_note_or_platform_invoice_of_restaurant_a(): void
    {
        $this->seed(DatabaseSeeder::class);
        $restA = Restaurant::query()->where('slug', 'dar-el-yasmine')->firstOrFail();
        $restB = Restaurant::query()->where('slug', 'atlas-coffee-roasters')->firstOrFail();
        $ownerA = $restA->memberships()->with('user')->firstOrFail()->user;

        $tokenB = $this->loginAs('founder@atlascoffee.local', 'AtlasStrong!2026#');

        $fixtureA = $this->createPaidOrder($restA, $ownerA);
        $invoiceA = app(CustomerInvoiceService::class)->issueFromOrder($fixtureA['order'], $ownerA);
        $creditNoteA = app(CreditNoteService::class)->issue($invoiceA, [
            'credit_type' => 'partial',
            'amount_minor' => 25000,
            'reason' => 'Tenant A internal adjustment',
        ], $ownerA);

        $plan = Plan::query()->where('code', 'basic')->firstOrFail();
        $platResA = app(SubscriptionBillingService::class)->subscribe($restA, $plan, 'monthly', 'sandbox_test', $ownerA);
        $platInvA = $platResA['platform_invoice'];

        // Cross-tenant customer invoice show & PDF blocked (403/404)
        $this->withToken($tokenB)
            ->withHeader('X-Restaurant-Id', (string) $restB->id)
            ->getJson("/api/v1/restaurant/invoices/{$invoiceA->uuid}")
            ->assertStatus(404);

        $this->withToken($tokenB)
            ->withHeader('X-Restaurant-Id', (string) $restB->id)
            ->get("/api/v1/restaurant/invoices/{$invoiceA->uuid}/pdf")
            ->assertStatus(404);

        // Cross-tenant credit note PDF blocked
        $this->withToken($tokenB)
            ->withHeader('X-Restaurant-Id', (string) $restB->id)
            ->get("/api/v1/restaurant/credit-notes/{$creditNoteA->uuid}/pdf")
            ->assertStatus(404);

        // Cross-tenant platform invoice read & PDF blocked
        $this->withToken($tokenB)
            ->withHeader('X-Restaurant-Id', (string) $restB->id)
            ->getJson("/api/v1/platform/billing/invoices/{$platInvA->uuid}")
            ->assertStatus(404);

        $this->withToken($tokenB)
            ->withHeader('X-Restaurant-Id', (string) $restB->id)
            ->get("/api/v1/platform/billing/invoices/{$platInvA->uuid}/pdf")
            ->assertStatus(404);
    }
}
