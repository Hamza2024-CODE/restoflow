<?php

namespace App\Contracts;

use App\Models\CashRegisterSession;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;

/**
 * Pluggable payment gateway contract separating manual POS tender capture
 * (cash, manual_card, manual_other) from future authenticated online gateways.
 */
interface PaymentGatewayInterface
{
    public function providerCode(): string;

    /**
     * Indicates whether settlements are verified offline/manually at the counter rather than via online gateway API.
     */
    public function isManualSettlement(): bool;

    /**
     * @param  array<string, mixed>  $paymentLine
     * @return array{
     *     status: string,
     *     provider: string,
     *     method: string,
     *     amount_minor: int,
     *     received_minor: int,
     *     change_due_minor: int,
     *     affects_drawer: bool,
     *     external_reference: string|null,
     *     notes: string|null,
     *     metadata: array<string, mixed>
     * }
     */
    public function captureForOrder(
        Order $order,
        array $paymentLine,
        User $cashier,
        ?CashRegisterSession $session
    ): array;

    /**
     * @return array{
     *     status: string,
     *     provider: string,
     *     is_manual_settlement: bool,
     *     affects_drawer: bool,
     *     reference: string|null,
     *     metadata: array<string, mixed>
     * }
     */
    public function refundPayment(Payment $payment, int $amountMinor, string $reason, User $actor): array;
}
