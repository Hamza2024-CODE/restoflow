<?php

namespace App\Services\Payments;

use App\Contracts\PaymentGatewayInterface;
use App\Enums\PaymentStatus;
use App\Models\CashRegisterSession;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class CashPaymentGateway implements PaymentGatewayInterface
{
    public function providerCode(): string
    {
        return 'pos_cash';
    }

    public function isManualSettlement(): bool
    {
        return true;
    }

    public function captureForOrder(Order $order, array $paymentLine, User $cashier, ?CashRegisterSession $session): array
    {
        $amountMinor = (int) ($paymentLine['amount_minor'] ?? 0);
        $receivedMinor = isset($paymentLine['received_minor'])
            ? (int) $paymentLine['received_minor']
            : $amountMinor;

        if ($amountMinor <= 0) {
            throw ValidationException::withMessages(['payments' => ['Cash payment amount must be strictly positive.']]);
        }

        if ($receivedMinor < $amountMinor) {
            throw ValidationException::withMessages(['payments' => ['Cash tendered must be greater than or equal to the applied cash amount.']]);
        }

        $changeDueMinor = $receivedMinor - $amountMinor;

        return [
            'status' => PaymentStatus::PAID->value,
            'provider' => $this->providerCode(),
            'method' => 'cash',
            'amount_minor' => $amountMinor,
            'received_minor' => $receivedMinor,
            'change_due_minor' => $changeDueMinor,
            'affects_drawer' => true,
            'external_reference' => null,
            'notes' => isset($paymentLine['notes']) ? mb_substr(trim(strip_tags((string) $paymentLine['notes'])), 0, 280) : null,
            'metadata' => [
                'settlement_type' => 'manual_cash_drawer',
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
            'affects_drawer' => true,
            'reference' => 'CASH-REF-'.mb_strtoupper(substr($payment->uuid, 0, 8)),
            'metadata' => [
                'settlement_type' => 'manual_cash_drawer_refund',
                'reason' => $reason,
                'actor_id' => $actor->id,
            ],
        ];
    }
}
