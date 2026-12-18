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
 * Manual alternative tender adapter (meal voucher, bank transfer confirmation, QR instant wallet manually verified).
 */
class ManualOtherPaymentGateway implements PaymentGatewayInterface
{
    public function providerCode(): string
    {
        return 'pos_manual_other';
    }

    public function isManualSettlement(): bool
    {
        return true;
    }

    public function captureForOrder(Order $order, array $paymentLine, User $cashier, ?CashRegisterSession $session): array
    {
        $amountMinor = (int) ($paymentLine['amount_minor'] ?? 0);
        if ($amountMinor <= 0) {
            throw ValidationException::withMessages(['payments' => ['Payment amount must be strictly positive.']]);
        }

        if (isset($paymentLine['card_number']) || isset($paymentLine['cvv']) || isset($paymentLine['pin'])) {
            throw ValidationException::withMessages([
                'payments' => ['Sensitive card credentials (PAN, CVV, PIN) cannot be accepted or stored.'],
            ]);
        }

        $externalRef = isset($paymentLine['external_reference'])
            ? mb_substr(trim(strip_tags((string) $paymentLine['external_reference'])), 0, 120)
            : null;

        return [
            'status' => PaymentStatus::PAID->value,
            'provider' => $this->providerCode(),
            'method' => 'manual_other',
            'amount_minor' => $amountMinor,
            'received_minor' => $amountMinor,
            'change_due_minor' => 0,
            'affects_drawer' => false,
            'external_reference' => $externalRef,
            'notes' => isset($paymentLine['notes']) ? mb_substr(trim(strip_tags((string) $paymentLine['notes'])), 0, 280) : null,
            'metadata' => [
                'settlement_type' => 'manual_other_tender',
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
            'reference' => 'MOTH-REF-'.mb_strtoupper(substr($payment->uuid, 0, 8)),
            'metadata' => [
                'settlement_type' => 'manual_other_refund_recorded',
                'is_automated_gateway_refund' => false,
                'reason' => $reason,
                'actor_id' => $actor->id,
            ],
        ];
    }
}
