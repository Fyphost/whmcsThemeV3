<?php

declare(strict_types=1);

namespace DedicatedCart\Payments;

/**
 * Common contract for payment gateways used by the cart.
 */
interface PaymentGateway
{
    /**
     * The WHMCS gateway module name (used when recording payments so WHMCS
     * automation attributes them to the right module).
     */
    public function moduleName(): string;

    /**
     * Whether the gateway has usable credentials.
     */
    public function isConfigured(): bool;
}
