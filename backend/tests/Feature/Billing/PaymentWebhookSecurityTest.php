<?php

namespace Tests\Feature\Billing;

use App\Models\PaymentWebhookEvent;
use App\Models\Plan;
use App\Models\Restaurant;
use App\Services\SubscriptionBillingService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentWebhookSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_rejects_invalid_signature_and_stale_timestamp_and_amount_mismatch(): void
    {
        $this->seed(DatabaseSeeder::class);
        $secret = 'test-hmac-secret-phase8';
        config()->set('services.billing.sandbox_webhook_secret', $secret);
        config()->set('services.billing.webhook_tolerance_seconds', 300);

        $restaurant = Restaurant::query()->where('slug', 'dar-el-yasmine')->firstOrFail();
        $plan = Plan::query()->where('code', 'basic')->firstOrFail();
        $subRes = app(SubscriptionBillingService::class)->subscribe($restaurant, $plan, 'monthly', 'sandbox_test');
        $invoice = $subRes['platform_invoice'];

        $payload = json_encode([
            'id' => 'evt_bad_sig_1',
            'type' => 'checkout.paid',
            'data' => [
                'transaction_id' => $subRes['payment']->gateway_transaction_id,
                'invoice_number' => $invoice->invoice_number,
                'amount_minor' => $invoice->total_minor,
                'currency' => $invoice->currency_code,
            ],
        ]);

        // 1. Forged signature rejected with 401
        $this->call('POST', '/api/v1/webhooks/payments/sandbox_test', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => 'deadbeefforgedsignature',
            'HTTP_X_WEBHOOK_TIMESTAMP' => (string) now()->timestamp,
        ], $payload)->assertStatus(401);
        $this->assertNotSame('paid', $invoice->fresh()->status);

        // 2. Stale timestamp rejected (replay protection)
        $staleTs = (string) (now()->timestamp - 900);
        $staleSig = hash_hmac('sha256', $staleTs.'.'.$payload, $secret);
        $this->call('POST', '/api/v1/webhooks/payments/sandbox_test', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => $staleSig,
            'HTTP_X_WEBHOOK_TIMESTAMP' => $staleTs,
        ], $payload)->assertStatus(401);

        // 3. Amount mismatch rejected even with valid signature
        $tampered = json_encode([
            'id' => 'evt_tamper_amount_1',
            'type' => 'checkout.paid',
            'data' => [
                'transaction_id' => $subRes['payment']->gateway_transaction_id,
                'invoice_number' => $invoice->invoice_number,
                'amount_minor' => 100, // tampered!
                'currency' => $invoice->currency_code,
            ],
        ]);
        $ts = (string) now()->timestamp;
        $sig = hash_hmac('sha256', $ts.'.'.$tampered, $secret);
        $this->call('POST', '/api/v1/webhooks/payments/sandbox_test', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => $sig,
            'HTTP_X_WEBHOOK_TIMESTAMP' => $ts,
        ], $tampered)->assertStatus(422);

        $this->assertSame('issued', $invoice->fresh()->status);
        $this->assertDatabaseHas('payment_webhook_events', [
            'external_event_id' => 'evt_tamper_amount_1',
            'status' => 'rejected',
        ]);
        $this->assertGreaterThanOrEqual(2, PaymentWebhookEvent::query()->count());
    }
}
