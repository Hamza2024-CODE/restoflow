<?php

namespace App\Services\Billing\Gateways;

use App\Contracts\SubscriptionPaymentGatewayInterface;
use App\Models\PlatformInvoice;
use App\Models\SubscriptionPayment;
use Illuminate\Support\Str;

/**
 * Manual Bank / CCP Transfer Adapter requiring explicit platform administrator verification.
 */
class ManualTransferGateway implements SubscriptionPaymentGatewayInterface
{
    public function providerCode(): string
    {
        return 'manual_transfer';
    }

    public function configurationStatus(): string
    {
        return 'manual';
    }

    public function supportsAutomatedCheckout(): bool
    {
        return false;
    }

    public function createCheckoutSession(
        SubscriptionPayment $payment,
        PlatformInvoice $platformInvoice,
        array $options = []
    ): array {
        $ref = 'MAN-'.mb_strtoupper(Str::random(10));

        return [
            'provider' => $this->providerCode(),
            'status' => 'submitted',
            'gateway_transaction_id' => $ref,
            'checkout_url' => null,
            'requires_manual_verification' => true,
            'metadata' => [
                'instructions' => 'Submit bank or CCP transfer receipt reference; platform administrator must verify before activation.',
            ],
        ];
    }

    public function fetchPaymentStatus(SubscriptionPayment $payment): array
    {
        return [
            'status' => (string) $payment->status,
            'external_reference' => $payment->reference_number ?: $payment->gateway_transaction_id,
            'raw_status' => 'manual_'.($payment->status ?: 'pending'),
        ];
    }

    public function verifyWebhookSignature(string $rawPayload, ?string $signatureHeader, ?string $timestampHeader = null): bool
    {
        // Manual transfers never accept automated webhooks
        return false;
    }

    public function parseWebhookEvent(array $payload): array
    {
        return [
            'external_event_id' => '',
            'event_type' => 'unsupported',
            'gateway_transaction_id' => null,
            'platform_invoice_number' => null,
            'amount_minor' => null,
            'currency_code' => null,
            'status' => 'unknown',
            'sanitized_payload' => [],
        ];
    }

    public function refundPayment(SubscriptionPayment $payment, int $amountMinor, string $reason): array
    {
        return [
            'supported' => false,
            'status' => 'manual_refund_required',
            'refund_reference' => null,
        ];
    }
}
