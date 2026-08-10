<?php

declare(strict_types=1);

namespace DedicatedCart\Cart;

/**
 * A single line in the cart. Stores only the user's choices - never prices.
 * Prices are always recomputed live from WHMCS so the cart can never drift
 * from the configured product/option pricing.
 *
 * config_selections is a list of:
 *   ['configid' => int, 'optionid' => int, 'qty' => int]
 * where optionid is the selected tblproductconfigoptionssub id (for
 * dropdown/radio/yesno) and qty is used for quantity-type options.
 */
final class CartItem
{
    /**
     * @param array<int,array{configid:int,optionid:int,qty:int}> $configSelections
     */
    public function __construct(
        public string $lineId,
        public int $productId,
        public string $billingCycle,
        public array $configSelections = [],
        public string $domain = '',
        public int $quantity = 1,
        public float $domainPrice = 0.0
    ) {
    }

    public static function newLineId(): string
    {
        return bin2hex(random_bytes(8));
    }

    /**
     * @param array<string,mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $selections = [];
        foreach (($data['config_selections'] ?? []) as $sel) {
            $selections[] = [
                'configid' => (int) ($sel['configid'] ?? 0),
                'optionid' => (int) ($sel['optionid'] ?? 0),
                'qty'      => (int) ($sel['qty'] ?? 1),
            ];
        }

        return new self(
            (string) ($data['line_id'] ?? self::newLineId()),
            (int) ($data['product_id'] ?? 0),
            (string) ($data['billing_cycle'] ?? 'monthly'),
            $selections,
            (string) ($data['domain'] ?? ''),
            max(1, (int) ($data['quantity'] ?? 1)),
            (float) ($data['domain_price'] ?? 0)
        );
    }

    /**
     * @return array<string,mixed>
     */
    public function toArray(): array
    {
        return [
            'line_id'           => $this->lineId,
            'product_id'        => $this->productId,
            'billing_cycle'     => $this->billingCycle,
            'config_selections' => $this->configSelections,
            'domain'            => $this->domain,
            'quantity'          => $this->quantity,
            'domain_price'      => $this->domainPrice,
        ];
    }
}
