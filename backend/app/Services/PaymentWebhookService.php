<?php

namespace App\Services;

use App\Enums\SubscriptionStatus;
use App\Models\PaymentWebhookEvent;
use App\Models\PlatformInvoice;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Services\Billing\SubscriptionGatewayRegistry;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Cryptographic, idempotent webhook ingestion handler for Domain B subscription gateways.
 * Verifies raw HMAC signatures, enforces timestamp tolerance, blocks duplicate replays,
 * validates currency/amount integrity, and never logs payment secrets.
 */
class PaymentWebhookService
{
    public function __construct(
        private readonly SubscriptionGatewayRegistry $gateways,
        private readonly SubscriptionBillingService $billing,
    ) {}

    /**
     * @return array{http_status: int, outcome: string, event_id: ?string, message: string}
     */
    public function handle(
        string $provider,
        string $rawPayload,
        ?string $signatureHeader,
        ?string $timestampHeader = null
    ): array {
        try {
            $adapter = $this->gateways->resolve($provider);
        } catch (\InvalidArgumentException) {
            return [
                'http_status' => 404,
                'outcome' => 'unknown_provider',
                'event_id' => null,
                'message' => 'Unknown payment gateway provider.',
            ];
        }

        $signatureValid = $adapter->verifyWebhookSignature($rawPayload, $signatureHeader, $timestampHeader);
        $decoded = json_decode($rawPayload, true);
        if (! is_array($decoded)) {
            return [
                'http_status' => 400,
                'outcome' => 'invalid_json',
                'event_id' => null,
                'message' => 'Malformed webhook JSON payload.',
            ];
        }

        $parsed = $adapter->parseWebhookEvent($decoded);
        $externalEventId = $parsed['external_event_id'];
        if ($externalEventId === '') {
            return [
                'http_status' => 422,
                'outcome' => 'missing_event_id',
                'event_id' => null,
                'message' => 'Webhook payload is missing an event identifier.',
            ];
        }

        $payloadHash = hash('sha256', $rawPayload);

        if (! $signatureValid) {
            // Log rejected attempt safely without overwriting legitimate processed events
            $exists = PaymentWebhookEvent::query()
                ->where('provider', $provider)
                ->where('external_event_id', $externalEventId)
                ->exists();
            if (! $exists) {
                try {
                    PaymentWebhookEvent::query()->create([
                        'uuid' => (string) Str::uuid(),
                        'provider' => $provider,
                        'external_event_id' => $externalEventId,
                        'signature_valid' => false,
                        'event_type' => $parsed['event_type'],
                        'status' => 'rejected',
                        'payload_hash' => $payloadHash,
                        'payload_sanitized' => $parsed['sanitized_payload'],
                        'error_message' => 'Invalid or expired HMAC webhook signature.',
                        'received_at' => now(),
                    ]);
                } catch (QueryException) {
                    // Race harmless for rejected log
                }
            }

            return [
                'http_status' => 401,
                'outcome' => 'invalid_signature',
                'event_id' => $externalEventId,
                'message' => 'Invalid or expired webhook signature.',
            ];
        }

        // Atomic deduplication / replay protection
        try {
            $event = PaymentWebhookEvent::query()->create([
                'uuid' => (string) Str::uuid(),
                'provider' => $provider,
                'external_event_id' => $externalEventId,
                'signature_valid' => true,
                'event_type' => $parsed['event_type'],
                'status' => 'received',
                'payload_hash' => $payloadHash,
                'payload_sanitized' => $parsed['sanitized_payload'],
                'received_at' => now(),
            ]);
        } catch (QueryException) {
            return [
                'http_status' => 200,
                'outcome' => 'duplicate_ignored',
                'event_id' => $externalEventId,
                'message' => 'Duplicate webhook event ignored idempotently.',
            ];
        }

        return DB::transaction(function () use ($event, $parsed, $provider): array {
            $payment = null;
            if ($parsed['gateway_transaction_id']) {
                $payment = SubscriptionPayment::withoutGlobalScopes()
                    ->where('gateway_provider', $provider)
                    ->where('gateway_transaction_id', $parsed['gateway_transaction_id'])
                    ->lockForUpdate()
                    ->first();
            }

            $invoice = null;
            if ($parsed['platform_invoice_number']) {
                $invoice = PlatformInvoice::withoutGlobalScopes()
                    ->where('invoice_number', $parsed['platform_invoice_number'])
                    ->lockForUpdate()
                    ->first();
            }

            if (! $invoice && $payment && ! empty($payment->metadata['platform_invoice_number'])) {
                $invoice = PlatformInvoice::withoutGlobalScopes()
                    ->where('invoice_number', $payment->metadata['platform_invoice_number'])
                    ->lockForUpdate()
                    ->first();
            }

            if (! $invoice && ! $payment) {
                $event->forceFill([
                    'status' => 'ignored',
                    'error_message' => 'No matching platform invoice or payment transaction found.',
                    'processed_at' => now(),
                ])->save();

                return [
                    'http_status' => 200,
                    'outcome' => 'ignored_unmatched',
                    'event_id' => $event->external_event_id,
                    'message' => 'Webhook accepted but matched no pending billing record.',
                ];
            }

            if ($parsed['status'] === 'paid' && $invoice) {
                // Verify amount and currency match invoice strictly
                if ($parsed['amount_minor'] !== null && (int) $parsed['amount_minor'] !== (int) $invoice->total_minor) {
                    $event->forceFill([
                        'status' => 'rejected',
                        'error_message' => 'Webhook amount mismatch against issued platform invoice.',
                        'processed_at' => now(),
                    ])->save();

                    return [
                        'http_status' => 422,
                        'outcome' => 'amount_mismatch',
                        'event_id' => $event->external_event_id,
                        'message' => 'Payment amount mismatch detected.',
                    ];
                }

                if ($parsed['currency_code'] !== null && mb_strtoupper($parsed['currency_code']) !== mb_strtoupper($invoice->currency_code)) {
                    $event->forceFill([
                        'status' => 'rejected',
                        'error_message' => 'Webhook currency mismatch against issued platform invoice.',
                        'processed_at' => now(),
                    ])->save();

                    return [
                        'http_status' => 422,
                        'outcome' => 'currency_mismatch',
                        'event_id' => $event->external_event_id,
                        'message' => 'Payment currency mismatch detected.',
                    ];
                }

                $this->billing->markPlatformInvoicePaid($invoice, $payment, $parsed['gateway_transaction_id']);
            } elseif (in_array($parsed['status'], ['failed', 'cancelled'], true)) {
                if ($payment && $payment->status !== 'verified') {
                    $payment->forceFill([
                        'status' => $parsed['status'] === 'cancelled' ? 'cancelled' : 'failed',
                        'rejection_reason' => 'Gateway reported '.$parsed['event_type'],
                    ])->save();
                }

                if ($invoice && $invoice->status !== 'paid') {
                    $subscription = Subscription::withoutGlobalScopes()->lockForUpdate()->find($invoice->subscription_id);
                    if ($subscription && $subscription->status === SubscriptionStatus::ACTIVE) {
                        $graceDays = max(1, (int) config('services.billing.grace_period_days', 7));
                        $subscription->forceFill([
                            'status' => SubscriptionStatus::PAST_DUE,
                            'past_due_at' => now(),
                            'grace_ends_at' => $subscription->grace_ends_at ?: now()->addDays($graceDays),
                            'billing_retry_count' => $subscription->billing_retry_count + 1,
                            'last_retry_at' => now(),
                        ])->save();
                        $this->billing->recordEvent($subscription, 'payment.failed', SubscriptionStatus::ACTIVE->value, SubscriptionStatus::PAST_DUE->value, null, [
                            'event_id' => $event->external_event_id,
                            'provider' => $provider,
                        ]);
                    }
                }
            }

            $event->forceFill([
                'status' => 'processed',
                'processed_at' => now(),
            ])->save();

            return [
                'http_status' => 200,
                'outcome' => 'processed',
                'event_id' => $event->external_event_id,
                'message' => 'Webhook event processed successfully.',
            ];
        });
    }
}
