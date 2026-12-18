<?php

namespace Tests\Feature\Billing;

use App\Models\Plan;
use App\Models\Restaurant;
use App\Services\CustomerInvoiceService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BillingRbacTest extends TestCase
{
    use CreatesBillingTestFixtures, RefreshDatabase;

    public function test_enforces_phase_8_rbac_across_kitchen_cashier_owner_and_developer_endpoints(): void
    {
        $this->seed(DatabaseSeeder::class);
        $restaurant = Restaurant::query()->where('slug', 'dar-el-yasmine')->firstOrFail();
        $ownerToken = $this->loginAs('owner@elyasmine.local', 'OwnerStrong!2026#');
        $cashierToken = $this->loginAs('pos.cashier@elyasmine.local', 'CashierStrong!2026#');
        $kitchenToken = $this->loginAs('kitchen@elyasmine.local', 'KitchenStrong!2026#');

        $fixture = $this->createPaidOrder($restaurant);
        $invoice = app(CustomerInvoiceService::class)->issueFromOrder($fixture['order']);
        $plan = Plan::query()->where('code', 'basic')->firstOrFail();

        // Kitchen staff cannot access invoices or platform billing
        $this->withToken($kitchenToken)
            ->withHeader('X-Restaurant-Id', (string) $restaurant->id)
            ->getJson('/api/v1/restaurant/invoices')
            ->assertForbidden();

        $this->withToken($kitchenToken)
            ->withHeader('X-Restaurant-Id', (string) $restaurant->id)
            ->getJson('/api/v1/platform/subscription')
            ->assertForbidden();

        // Cashier can view/issue invoices and request credit note (saved as pending_approval),
        // but CANNOT approve credit notes, subscribe/change plans, or hit developer billing endpoints
        app('auth')->forgetGuards();
        $this->withToken($cashierToken)
            ->withHeader('X-Restaurant-Id', (string) $restaurant->id)
            ->getJson('/api/v1/restaurant/invoices')
            ->assertOk();

        $pendingCn = $this->withToken($cashierToken)
            ->withHeader('X-Restaurant-Id', (string) $restaurant->id)
            ->postJson("/api/v1/restaurant/invoices/{$invoice->uuid}/credit-notes", [
                'credit_type' => 'partial',
                'amount_minor' => 20000,
                'reason' => 'Cashier requested refund note',
            ])
            ->assertCreated();
        $this->assertSame('pending_approval', $pendingCn->json('data.status'));

        $this->withToken($cashierToken)
            ->withHeader('X-Restaurant-Id', (string) $restaurant->id)
            ->postJson('/api/v1/restaurant/credit-notes/'.$pendingCn->json('data.uuid').'/approve')
            ->assertForbidden();

        $this->withToken($cashierToken)
            ->withHeader('X-Restaurant-Id', (string) $restaurant->id)
            ->postJson('/api/v1/platform/subscription/subscribe', [
                'plan_id' => $plan->id,
                'billing_cycle' => 'monthly',
                'provider' => 'sandbox_test',
            ])
            ->assertForbidden();

        // Owner CAN approve credit note, view billing, but CANNOT access developer platform endpoints
        app('auth')->forgetGuards();
        $this->withToken($ownerToken)
            ->withHeader('X-Restaurant-Id', (string) $restaurant->id)
            ->postJson('/api/v1/restaurant/credit-notes/'.$pendingCn->json('data.uuid').'/approve')
            ->assertOk()
            ->assertJsonPath('data.status', 'issued');

        $this->withToken($ownerToken)
            ->getJson('/api/v1/developer/billing/webhooks')
            ->assertForbidden();
    }
}
