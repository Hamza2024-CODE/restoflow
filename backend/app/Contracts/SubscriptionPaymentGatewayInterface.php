<?php

namespace App\Contracts;

use App\Models\PlatformInvoice;
use App\Models\SubscriptionPayment;

/**
 * Provider-neutral subscription payment gateway contract for Domain B (Platform SaaS Billing).
 * Adapters must never store PAN/CVV/PIN data or claim settlement from browser redirect parameters.
 */
interface SubscriptionPaymentGatewayInterface
{
    public function providerCode(): string;

    /**
     * Human-readable adapter configuration state: 'sandbox' | 'manual' | 'live' | 'pending_credentials'.
     */
    public function configurationStatus(): string;

    public function supportsAutomatedCheckout(): bool;

    /**
     * Create a payment checkout session with the upstream provider (or sandbox/manual stub).
     *
     * @param  array<string, mixed>  $options
     * @return array{
     *   provider: string,
     *   status: string,
     *   gateway_transaction_id: string,
     *   checkout_url: ?string,
     *   requires_manual_verification: bool,
     *   metadata: array<string, mixed>
     * }
     */
    public function createCheckoutSession(
        SubscriptionPayment $payment,
        PlatformInvoice $platformInvoice,
        array $options = []
    ): array;

    /**
     * Query provider status for reconciliation.
     *
     * @return array{status: string, external_reference: ?string, raw_status: string}
     */
    public function fetchPaymentStatus(SubscriptionPayment $payment): array;

    /**
     * Cryptographically verify incoming webhook signature header against raw HTTP payload bytes.
     */
    public function verifyWebhookSignature(string $rawPayload, ?string $signatureHeader, ?string $timestampHeader = null): bool;

    /**
     * Parse raw JSON webhook body into a normalized immutable event envelope.
     *
     * @param  array<string, mixed>  $payload
     * @return array{
     *   external_event_id: string,
     *   event_type: string,
     *   gateway_transaction_id: ?string,
     *   platform_invoice_number: ?string,
     *   amount_minor: ?int,
     *   currency_code: ?string,
     *   status: string,
     *   sanitized_payload: array<string, mixed>
     * }
     */
    public function parseWebhookEvent(array $payload): array;

    /**
     * Initiate a refund where the upstream gateway supports automated refunds.
     *
     * @return array{supported: bool, status: string, refund_reference: ?string}
     */
    public function refundPayment(SubscriptionPayment $payment, int $amountMinor, string $reason): array;
}
