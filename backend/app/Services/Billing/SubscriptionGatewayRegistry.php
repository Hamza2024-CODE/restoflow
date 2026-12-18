<?php

namespace App\Services\Billing;

use App\Contracts\SubscriptionPaymentGatewayInterface;
use App\Services\Billing\Gateways\ChargilyPayV2Gateway;
use App\Services\Billing\Gateways\ManualTransferGateway;
use App\Services\Billing\Gateways\SandboxTestGateway;
use InvalidArgumentException;

class SubscriptionGatewayRegistry
{
    /** @var array<string, SubscriptionPaymentGatewayInterface> */
    private array $adapters = [];

    public function __construct(
        SandboxTestGateway $sandbox,
        ManualTransferGateway $manual,
        ChargilyPayV2Gateway $chargily,
    ) {
        $this->register($sandbox);
        $this->register($manual);
        $this->register($chargily);
    }

    public function register(SubscriptionPaymentGatewayInterface $adapter): void
    {
        $this->adapters[$adapter->providerCode()] = $adapter;
    }

    public function resolve(string $provider): SubscriptionPaymentGatewayInterface
    {
        if (! isset($this->adapters[$provider])) {
            throw new InvalidArgumentException("Unsupported subscription payment gateway [{$provider}].");
        }

        return $this->adapters[$provider];
    }

    /**
     * Public safe adapter catalog (never exposes secrets/keys).
     *
     * @return array<int, array{code: string, status: string, supports_automated_checkout: bool}>
     */
    public function catalog(): array
    {
        $list = [];
        foreach ($this->adapters as $code => $adapter) {
            $list[] = [
                'code' => $code,
                'status' => $adapter->configurationStatus(),
                'supports_automated_checkout' => $adapter->supportsAutomatedCheckout(),
            ];
        }

        return $list;
    }
}
