<?php

namespace App\Services\Billing\Gateways;

use App\Contracts\SubscriptionPaymentGatewayInterface;
use App\Models\PlatformInvoice;
use App\Models\SubscriptionPayment;
use Illuminate\Support\Str;

/**
 * Deterministic Sandbox / Test Gateway Adapter for automated QA and local verification.
 * Uses HMAC-SHA256 webhook verification with timestamp replay protection.
 */
class SandboxTestGateway implements SubscriptionPaymentGatewayInterface
{
    public function providerCode(): string
    {
        return 'sandbox_test';
    }

    public function configurationStatus(): string
    {
        return 'sandbox';
    }

    public function supportsAutomatedCheckout(): bool
    {
        return true;
    }

    public function createCheckoutSession(
        SubscriptionPayment $payment,
        PlatformInvoice $platformInvoice,
        array $options = []
    ): array {
        $txId = 'sbx_'.Str::lower(Str::random(24));
        $baseUrl = rtrim((string) config('app.url', 'http://localhost'), '/');

        return [
            'provider' => $this->providerCode(),
            'status' => 'pending',
            'gateway_transaction_id' => $txId,
            'checkout_url' => "{$baseUrl}/app/billing?checkout=sandbox&tx={$txId}&invoice={$platformInvoice->invoice_number}",
            'requires_manual_verification' => false,
            'metadata' => [
                'mode' => 'sandbox_test',
                'note' => 'Simulated checkout session. Settlement requires signed webhook confirmation.',
            ],
        ];
    }

    public function fetchPaymentStatus(SubscriptionPayment $payment): array
    {
        return [
            'status' => (string) $payment->status,
            'external_reference' => $payment->gateway_transaction_id,
            'raw_status' => 'sandbox_'.($payment->status ?: 'pending'),
        ];
    }

    public function verifyWebhookSignature(string $rawPayload, ?string $signatureHeader, ?string $timestampHeader = null): bool
    {
        $secret = (string) config('services.billing.sandbox_webhook_secret', '');
        if ($secret === '' || ! $signatureHeader) {
            return false;
        }

        if ($timestampHeader !== null && $timestampHeader !== '') {
            if (! ctype_digit($timestampHeader)) {
                return false;
            }
            $tolerance = max(30, (int) config('services.billing.webhook_tolerance_seconds', 300));
            if (abs(now()->timestamp - (int) $timestampHeader) > $tolerance) {
                return false;
            }
            $signedContent = $timestampHeader.'.'.$rawPayload;
        } else {
            $signedContent = $rawPayload;
        }

        $expected = hash_hmac('sha256', $signedContent, $secret);
        $provided = trim(preg_replace('/^sha256=/', '', $signatureHeader) ?? '');

        return hash_equals($expected, $provided);
    }

    public function parseWebhookEvent(array $payload): array
    {
        $eventId = (string) ($payload['id'] ?? $payload['event_id'] ?? '');
        $type = (string) ($payload['type'] ?? 'payment.unknown');
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : $payload;

        $normalizedStatus = match ($type) {
            'checkout.paid', 'payment.succeeded' => 'paid',
            'checkout.failed', 'payment.failed' => 'failed',
            'checkout.canceled', 'payment.cancelled' => 'cancelled',
            'payment.refunded' => 'refunded',
            default => 'unknown',
        };

        return [
            'external_event_id' => $eventId,
            'event_type' => $type,
            'gateway_transaction_id' => isset($data['transaction_id']) ? (string) $data['transaction_id'] : null,
            'platform_invoice_number' => isset($data['invoice_number']) ? (string) $data['invoice_number'] : null,
            'amount_minor' => isset($data['amount_minor']) ? (int) $data['amount_minor'] : null,
            'currency_code' => isset($data['currency']) ? mb_strtoupper((string) $data['currency']) : null,
            'status' => $normalizedStatus,
            'sanitized_payload' => [
                'id' => $eventId,
                'type' => $type,
                'transaction_id' => $data['transaction_id'] ?? null,
                'invoice_number' => $data['invoice_number'] ?? null,
                'amount_minor' => $data['amount_minor'] ?? null,
                'currency' => $data['currency'] ?? null,
            ],
        ];
    }

    public function refundPayment(SubscriptionPayment $payment, int $amountMinor, string $reason): array
    {
        return [
            'supported' => true,
            'status' => 'sandbox_refunded',
            'refund_reference' => 'sbx_ref_'.Str::lower(Str::random(16)),
        ];
    }
}
