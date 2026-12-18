<?php

namespace App\Services\Billing\Gateways;

use App\Contracts\SubscriptionPaymentGatewayInterface;
use App\Models\PlatformInvoice;
use App\Models\SubscriptionPayment;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Chargily Pay API v2 Adapter (Algeria: CIB via SATIM & Edahabia via Algerie Poste).
 * Reference specification: https://pay.chargily.dz/test/api/v2/checkouts and HMAC-SHA256 `signature` header.
 * Marked as `pending_credentials` whenever live/test merchant secret keys are not configured locally.
 */
class ChargilyPayV2Gateway implements SubscriptionPaymentGatewayInterface
{
    public function providerCode(): string
    {
        return 'chargily_v2';
    }

    public function configurationStatus(): string
    {
        $enabled = (bool) config('services.chargily_v2.enabled', false);
        $secretKey = (string) config('services.chargily_v2.secret_key', '');
        $webhookSecret = (string) config('services.chargily_v2.webhook_secret', '');

        if (! $enabled || $secretKey === '' || $webhookSecret === '') {
            return 'pending_credentials';
        }

        return config('services.chargily_v2.mode', 'test') === 'live' ? 'live' : 'sandbox';
    }

    public function supportsAutomatedCheckout(): bool
    {
        return $this->configurationStatus() !== 'pending_credentials';
    }

    public function createCheckoutSession(
        SubscriptionPayment $payment,
        PlatformInvoice $platformInvoice,
        array $options = []
    ): array {
        if (! $this->supportsAutomatedCheckout()) {
            throw new RuntimeException('Chargily Pay v2 adapter is pending merchant API credentials configuration.');
        }

        $baseUrl = rtrim((string) config('services.chargily_v2.base_url'), '/');
        $secretKey = (string) config('services.chargily_v2.secret_key');
        $currency = mb_strtolower($platformInvoice->currency_code ?: 'dzd');
        $amountMajor = intdiv((int) $platformInvoice->total_minor, 10 ** max(0, (int) ($platformInvoice->currency_minor_unit ?: 2)));
        $successUrl = (string) ($options['success_url'] ?? rtrim((string) config('app.url'), '/').'/app/billing?status=returned');
        $failureUrl = (string) ($options['failure_url'] ?? rtrim((string) config('app.url'), '/').'/app/billing?status=cancelled');

        $response = Http::withToken($secretKey)
            ->acceptJson()
            ->timeout(15)
            ->post("{$baseUrl}/checkouts", [
                'amount' => $amountMajor,
                'currency' => $currency,
                'success_url' => $successUrl,
                'failure_url' => $failureUrl,
                'locale' => in_array($options['locale'] ?? '', ['ar', 'fr', 'en'], true) ? $options['locale'] : config('services.chargily_v2.locale', 'fr'),
                'description' => "RestoFlow Subscription Invoice {$platformInvoice->invoice_number}",
                'metadata' => [
                    'invoice_number' => $platformInvoice->invoice_number,
                    'subscription_payment_uuid' => $payment->uuid,
                    'restaurant_id' => $payment->restaurant_id,
                ],
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('Chargily Pay v2 checkout initialization failed with HTTP '.$response->status().'.');
        }

        $body = $response->json();

        return [
            'provider' => $this->providerCode(),
            'status' => 'pending',
            'gateway_transaction_id' => (string) ($body['id'] ?? ''),
            'checkout_url' => isset($body['checkout_url']) ? (string) $body['checkout_url'] : null,
            'requires_manual_verification' => false,
            'metadata' => [
                'mode' => config('services.chargily_v2.mode', 'test'),
                'entity' => $body['entity'] ?? 'checkout',
            ],
        ];
    }

    public function fetchPaymentStatus(SubscriptionPayment $payment): array
    {
        if (! $this->supportsAutomatedCheckout() || ! $payment->gateway_transaction_id) {
            return [
                'status' => (string) $payment->status,
                'external_reference' => $payment->gateway_transaction_id,
                'raw_status' => 'pending_credentials',
            ];
        }

        $baseUrl = rtrim((string) config('services.chargily_v2.base_url'), '/');
        $secretKey = (string) config('services.chargily_v2.secret_key');

        $response = Http::withToken($secretKey)
            ->acceptJson()
            ->timeout(15)
            ->get("{$baseUrl}/checkouts/{$payment->gateway_transaction_id}");

        if (! $response->successful()) {
            return [
                'status' => 'unknown',
                'external_reference' => $payment->gateway_transaction_id,
                'raw_status' => 'http_'.$response->status(),
            ];
        }

        $rawStatus = (string) ($response->json('status') ?? 'unknown');

        return [
            'status' => match ($rawStatus) {
                'paid' => 'paid',
                'failed' => 'failed',
                'canceled' => 'cancelled',
                default => 'pending',
            },
            'external_reference' => $payment->gateway_transaction_id,
            'raw_status' => $rawStatus,
        ];
    }

    public function verifyWebhookSignature(string $rawPayload, ?string $signatureHeader, ?string $timestampHeader = null): bool
    {
        $webhookSecret = (string) config('services.chargily_v2.webhook_secret', '');
        if ($webhookSecret === '' || ! $signatureHeader) {
            return false;
        }

        // Chargily Pay API v2 sends HMAC-SHA256 hex digest in the `signature` HTTP header
        $computed = hash_hmac('sha256', $rawPayload, $webhookSecret);

        return hash_equals($computed, trim($signatureHeader));
    }

    public function parseWebhookEvent(array $payload): array
    {
        $eventId = (string) ($payload['id'] ?? '');
        $eventType = (string) ($payload['type'] ?? 'unknown');
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
        $meta = is_array($data['metadata'] ?? null) ? $data['metadata'] : [];

        $amountMajor = isset($data['amount']) ? (int) $data['amount'] : null;
        $amountMinor = $amountMajor !== null ? $amountMajor * 100 : null;

        return [
            'external_event_id' => $eventId,
            'event_type' => $eventType,
            'gateway_transaction_id' => isset($data['id']) ? (string) $data['id'] : null,
            'platform_invoice_number' => isset($meta['invoice_number']) ? (string) $meta['invoice_number'] : null,
            'amount_minor' => $amountMinor,
            'currency_code' => isset($data['currency']) ? mb_strtoupper((string) $data['currency']) : null,
            'status' => match ($eventType) {
                'checkout.paid' => 'paid',
                'checkout.failed' => 'failed',
                'checkout.canceled' => 'cancelled',
                default => 'unknown',
            },
            'sanitized_payload' => [
                'id' => $eventId,
                'type' => $eventType,
                'checkout_id' => $data['id'] ?? null,
                'amount_minor' => $amountMinor,
                'currency' => isset($data['currency']) ? mb_strtoupper((string) $data['currency']) : null,
                'invoice_number' => $meta['invoice_number'] ?? null,
            ],
        ];
    }

    public function refundPayment(SubscriptionPayment $payment, int $amountMinor, string $reason): array
    {
        // Chargily Pay v2 automated refunds are not enabled via this adapter without live contract verification
        return [
            'supported' => false,
            'status' => 'manual_refund_required',
            'refund_reference' => null,
        ];
    }
}
