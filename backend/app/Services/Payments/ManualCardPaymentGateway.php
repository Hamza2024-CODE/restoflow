<?php

namespace App\Services\Payments;

use App\Contracts\PaymentGatewayInterface;
use App\Enums\PaymentStatus;
use App\Models\CashRegisterSession;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Records manual countertop card-terminal (TPE / CIB / Edahabia external machine) tenders.
 * Explicitly marked as manual settlement and NEVER stores card PANs, CVVs, or PINs.
 */
class ManualCardPaymentGateway implements PaymentGatewayInterface
{
    public function providerCode(): string
    {
        return 'pos_manual_card';
    }

    public function isManualSettlement(): bool
    {
        return true;
    }

    public function captureForOrder(Order $order, array $paymentLine, User $cashier, ?CashRegisterSession $session): array
    {
        $amountMinor = (int) ($paymentLine['amount_minor'] ?? 0);
        if ($amountMinor <= 0) {
            throw ValidationException::withMessages(['payments' => ['Card tender amount must be strictly positive.']]);
        }

        // Guard against cashier accidentally typing full card PANs into notes or references
        $externalRef = isset($paymentLine['external_reference'])
            ? trim(strip_tags((string) $paymentLine['external_reference']))
            : null;
        if ($externalRef !== null && preg_match('/\d{12,19}/', preg_replace('/[\s-]+/', '', $externalRef) ?: '')) {
            throw ValidationException::withMessages([
                'payments' => ['Full card numbers must never be entered or stored; use only terminal approval/receipt references.'],
            ]);
        }

        if (isset($paymentLine['card_number']) || isset($paymentLine['cvv']) || isset($paymentLine['pin'])) {
            throw ValidationException::withMessages([
                'payments' => ['Sensitive card credentials (PAN, CVV, PIN) cannot be accepted or stored.'],
            ]);
        }

        return [
            'status' => PaymentStatus::PAID->value,
            'provider' => $this->providerCode(),
            'method' => 'manual_card',
            'amount_minor' => $amountMinor,
            'received_minor' => $amountMinor,
            'change_due_minor' => 0,
            'affects_drawer' => false,
            'external_reference' => $externalRef ? mb_substr($externalRef, 0, 120) : null,
            'notes' => isset($paymentLine['notes']) ? mb_substr(trim(strip_tags((string) $paymentLine['notes'])), 0, 280) : null,
            'metadata' => [
                'settlement_type' => 'manual_external_card_terminal',
                'is_authenticated_online_payment' => false,
                'cashier_id' => $cashier->id,
                'session_uuid' => $session?->uuid,
            ],
        ];
    }

    public function refundPayment(Payment $payment, int $amountMinor, string $reason, User $actor): array
    {
        return [
            'status' => 'completed',
            'provider' => $this->providerCode(),
            'is_manual_settlement' => true,
            'affects_drawer' => false,
            'reference' => 'MCARD-REF-'.mb_strtoupper(substr($payment->uuid, 0, 8)),
            'metadata' => [
                'settlement_type' => 'manual_card_reversal_recorded',
                'is_automated_gateway_refund' => false,
                'reason' => $reason,
                'actor_id' => $actor->id,
            ],
        ];
    }
}
