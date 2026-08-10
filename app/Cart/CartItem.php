<?php

declare(strict_types=1);

namespace DedicatedCart\Cart;

/**
 * A single line in the cart. Stores only the user's choices - never prices.
 * Prices are always recomputed live from WHMCS so the cart can never drift
 * from the configured product/option/TLD pricing.
 *
 * A line is one of two kinds, distinguished by $type:
 *
 *   TYPE_PRODUCT - a WHMCS product (hosting/VPS/dedicated). $productId points
 *                  at tblproducts.id and $configSelections carries the chosen
 *                  configurable options. $domain is the optional hostname/free
 *                  domain attached to the service.
 *
 *   TYPE_DOMAIN  - a domain registration. $productId is 0, $domain holds the
 *                  full domain name and $domainConfig carries the registration
 *                  period, nameservers, WHOIS privacy and registrant choices.
 *
 * config_selections is a list of:
 *   ['configid' => int, 'optionid' => int, 'qty' => int]
 * where optionid is the selected tblproductconfigoptionssub id (for
 * dropdown/radio/yesno) and qty is used for quantity-type options.
 */
final class CartItem
{
    public const TYPE_PRODUCT = 'product';
    public const TYPE_DOMAIN = 'domain';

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
        public string $type = self::TYPE_PRODUCT,
        public ?DomainConfig $domainConfig = null
    ) {
        if ($this->type === self::TYPE_DOMAIN && $this->domainConfig === null) {
            $this->domainConfig = new DomainConfig();
        }
    }

    /**
     * Build a domain-registration line.
     */
    public static function domain(string $domain, ?DomainConfig $config = null): self
    {
        return new self(
            self::newLineId(),
            0,
            'annually',
            [],
            strtolower(trim($domain)),
            1,
            self::TYPE_DOMAIN,
            $config ?? new DomainConfig()
        );
    }

    public function isDomain(): bool
    {
        return $this->type === self::TYPE_DOMAIN;
    }

    public function isProduct(): bool
    {
        return !$this->isDomain();
    }

    /**
     * Never null for a domain line; use this to avoid null checks at call sites.
     */
    public function domainConfig(): DomainConfig
    {
        return $this->domainConfig ??= new DomainConfig();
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

        // Carts persisted before domain support existed have no "type" key and
        // must keep loading as product lines.
        $type = (string) ($data['type'] ?? self::TYPE_PRODUCT);
        if ($type !== self::TYPE_DOMAIN) {
            $type = self::TYPE_PRODUCT;
        }

        $domainConfig = null;
        if ($type === self::TYPE_DOMAIN) {
            $domainConfig = DomainConfig::fromArray(
                is_array($data['domain_config'] ?? null) ? $data['domain_config'] : []
            );
        }

        return new self(
            (string) ($data['line_id'] ?? self::newLineId()),
            (int) ($data['product_id'] ?? 0),
            (string) ($data['billing_cycle'] ?? 'monthly'),
            $selections,
            (string) ($data['domain'] ?? ''),
            max(1, (int) ($data['quantity'] ?? 1)),
            $type,
            $domainConfig
        );
    }

    /**
     * @return array<string,mixed>
     */
    public function toArray(): array
    {
        $data = [
            'line_id'           => $this->lineId,
            'type'              => $this->type,
            'product_id'        => $this->productId,
            'billing_cycle'     => $this->billingCycle,
            'config_selections' => $this->configSelections,
            'domain'            => $this->domain,
            'quantity'          => $this->quantity,
        ];

        if ($this->isDomain()) {
            $data['domain_config'] = $this->domainConfig()->toArray();
        }

        return $data;
    }
}
