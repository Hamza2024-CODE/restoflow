<?php

namespace App\Services\Payments;

use App\Contracts\PaymentGatewayInterface;
use Illuminate\Validation\ValidationException;

class PaymentGatewayRegistry
{
    /** @var array<string, PaymentGatewayInterface> */
    private array $gateways = [];

    public function __construct(
        CashPaymentGateway $cash,
        ManualCardPaymentGateway $manualCard,
        ManualOtherPaymentGateway $manualOther,
    ) {
        $this->gateways = [
            'cash' => $cash,
            'manual_card' => $manualCard,
            'manual_other' => $manualOther,
        ];
    }

    public function resolve(string $method): PaymentGatewayInterface
    {
        $normalized = mb_strtolower(trim($method));

        // Explicitly map stored provider codes back to method keys during refunds
        $normalized = match ($normalized) {
            'pos_cash' => 'cash',
            'pos_manual_card' => 'manual_card',
            'pos_manual_other' => 'manual_other',
            default => $normalized,
        };

        if (! isset($this->gateways[$normalized])) {
            throw ValidationException::withMessages([
                'payment_method' => ["Unsupported or unconfigured POS payment method [{$method}]."],
            ]);
        }

        return $this->gateways[$normalized];
    }

    /**
     * @return array<int, string>
     */
    public function supportedMethods(): array
    {
        return array_keys($this->gateways);
    }
}
