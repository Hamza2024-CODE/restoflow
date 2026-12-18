<?php

namespace Tests\Feature\Billing;

use App\Enums\SubscriptionStatus;
use App\Models\PaymentWebhookEvent;
use App\Models\Plan;
use App\Models\Restaurant;
use App\Services\SubscriptionBillingService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentWebhookIdempotencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_signed_webhook_settles_invoice_once_and_ignores_duplicate_delivery(): void
    {
        $this->seed(DatabaseSeeder::class);
        $secret = 'test-idempotency-secret-phase8';
        config()->set('services.billing.sandbox_webhook_secret', $secret);

        $restaurant = Restaurant::query()->where('slug', 'dar-el-yasmine')->firstOrFail();
        $plan = Plan::query()->where('code', 'professional')->firstOrFail();
        $subRes = app(SubscriptionBillingService::class)->subscribe($restaurant, $plan, 'monthly', 'sandbox_test');
        $invoice = $subRes['platform_invoice'];

        $payload = json_encode([
            'id' => 'evt_paid_once_1',
            'type' => 'checkout.paid',
            'data' => [
                'transaction_id' => $subRes['payment']->gateway_transaction_id,
                'invoice_number' => $invoice->invoice_number,
                'amount_minor' => $invoice->total_minor,
                'currency' => $invoice->currency_code,
            ],
        ]);
        $ts = (string) now()->timestamp;
        $sig = hash_hmac('sha256', $ts.'.'.$payload, $secret);

        $first = $this->call('POST', '/api/v1/webhooks/payments/sandbox_test', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => $sig,
            'HTTP_X_WEBHOOK_TIMESTAMP' => $ts,
        ], $payload)->assertOk();
        $first->assertJsonPath('outcome', 'processed');

        $second = $this->call('POST', '/api/v1/webhooks/payments/sandbox_test', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => $sig,
            'HTTP_X_WEBHOOK_TIMESTAMP' => $ts,
        ], $payload)->assertOk();
        $second->assertJsonPath('outcome', 'duplicate_ignored');

        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertSame(SubscriptionStatus::ACTIVE, $subRes['subscription']->fresh()->status);
        $this->assertSame(1, PaymentWebhookEvent::query()->where('external_event_id', 'evt_paid_once_1')->count());
    }
}
