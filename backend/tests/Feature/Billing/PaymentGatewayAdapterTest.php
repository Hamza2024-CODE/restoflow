<?php

namespace Tests\Feature\Billing;

use App\Models\PlatformInvoice;
use App\Models\SubscriptionPayment;
use App\Services\Billing\SubscriptionGatewayRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class PaymentGatewayAdapterTest extends TestCase
{
    use RefreshDatabase;

    public function test_registry_reports_sandbox_manual_and_pending_chargily_credentials_honestly(): void
    {
        config()->set('services.chargily_v2.enabled', false);
        config()->set('services.chargily_v2.secret_key', null);

        $registry = app(SubscriptionGatewayRegistry::class);
        $catalog = collect($registry->catalog())->keyBy('code');

        $this->assertSame('sandbox', $catalog['sandbox_test']['status']);
        $this->assertTrue($catalog['sandbox_test']['supports_automated_checkout']);

        $this->assertSame('manual', $catalog['manual_transfer']['status']);
        $this->assertFalse($catalog['manual_transfer']['supports_automated_checkout']);

        $this->assertSame('pending_credentials', $catalog['chargily_v2']['status']);
        $this->assertFalse($catalog['chargily_v2']['supports_automated_checkout']);
    }

    public function test_chargily_adapter_refuses_checkout_without_merchant_credentials(): void
    {
        config()->set('services.chargily_v2.enabled', false);
        $chargily = app(SubscriptionGatewayRegistry::class)->resolve('chargily_v2');

        $this->expectException(RuntimeException::class);
        $chargily->createCheckoutSession(
            new SubscriptionPayment,
            new PlatformInvoice
        );
    }
}
