<?php

declare(strict_types=1);

namespace DedicatedCart\Cart;

use DedicatedCart\WHMCS\ConfigOptionService;
use DedicatedCart\WHMCS\DomainPricingService;
use DedicatedCart\WHMCS\PricingService;
use DedicatedCart\WHMCS\ProductService;
use DedicatedCart\WHMCS\PromotionService;
use DedicatedCart\WHMCS\TaxService;

/**
 * Turns a set of CartItems into a fully-priced cart summary. All prices are
 * resolved live from the WHMCS product/option/pricing tables, then discount
 * and tax are layered on. The output is the exact structure consumed by
 * WHMCS\OrderService::createOrder().
 */
final class PriceCalculator
{
    /** Domain registration terms that map onto a WHMCS billing-cycle name. */
    private const DOMAIN_CYCLE_KEYS = [
        1 => 'annually',
        2 => 'biennially',
        3 => 'triennially',
    ];

    public function __construct(
        private ProductService $products,
        private ConfigOptionService $configOptions,
        private PricingService $pricing,
        private PromotionService $promotions,
        private TaxService $tax,
        private DomainPricingService $domainPricing
    ) {
    }

    /**
     * @param array<int,CartItem> $items
     * @param array{code:string}|null $promoInput
     * @param array<string,mixed>|null $client
     * @return array<string,mixed>
     */
    public function summarize(array $items, ?array $promoInput, int $currencyId, ?array $client = null): array
    {
        $currency = $this->pricing->currency($currencyId);
        $currencyId = (int) $currency['id'];

        $lineItems = [];
        $productIds = [];
        $itemsTotal = 0.0;
        $recurringTotal = 0.0;
        $savingsItems = 0.0;
        $domainsTotal = 0.0;

        $promoLines = [];

        foreach ($items as $item) {
            $line = $this->priceItem($item, $currencyId);
            if ($line === null) {
                continue;
            }
            $lineItems[] = $line;
            // Only real products take part in promo applicability ("appliesto"
            // holds tblproducts ids); domain lines carry product_id 0.
            if ((int) $line['product_id'] > 0) {
                $productIds[] = (int) $line['product_id'];
            }
            $promoLines[] = [
                'product_id' => (int) $line['product_id'],
                'amount'     => (float) $line['first_payment'],
            ];
            $itemsTotal += (float) $line['first_payment'];
            $recurringTotal += (float) $line['recurring'] + (float) $line['config_recurring'];
            $savingsItems += (float) ($line['savings_total'] ?? 0);
            $domainsTotal += (float) ($line['domain_price'] ?? 0);
        }

        $itemsTotal = round($itemsTotal, 2);
        $domainsTotal = round($domainsTotal, 2);
        $plansTotal = round($itemsTotal - $domainsTotal, 2);

        $domainCount = 0;
        foreach ($lineItems as $line) {
            if (($line['type'] ?? CartItem::TYPE_PRODUCT) === CartItem::TYPE_DOMAIN) {
                $domainCount++;
            }
        }

        // --- Promotion -------------------------------------------------------
        $promo = null;
        $discount = 0.0;
        $promoMessage = null;
        if ($promoInput && !empty($promoInput['code'])) {
            $result = $this->promotions->validate((string) $promoInput['code'], $productIds, $itemsTotal, $currencyId, $promoLines);
            if ($result['valid']) {
                $discount = (float) $result['discount'];
                $promo = [
                    'id'    => $result['id'] ?? 0,
                    'code'  => $result['code'] ?? '',
                    'type'  => $result['type'] ?? '',
                    'value' => $result['value'] ?? 0,
                ];
            } else {
                $promoMessage = $result['message'] ?? 'Invalid promo code.';
            }
        }

        $subtotal = round($itemsTotal - $discount, 2);

        // --- Tax -------------------------------------------------------------
        $country = strtoupper((string) ($client['country'] ?? ''));
        $state = (string) ($client['state'] ?? '');
        $tax = $this->tax->calculate($subtotal, $country, $state);

        $total = round($subtotal + (float) $tax['total'], 2);

        // Total savings shown to the customer = anchor-vs-actual savings on every
        // line + any promo discount.
        $savingsTotal = round($savingsItems + $discount, 2);

        return [
            'items'          => $lineItems,
            'currency'       => $currency,
            'item_count'     => count($lineItems),
            'domain_count'   => $domainCount,
            'product_count'  => count($lineItems) - $domainCount,
            'items_total'    => $itemsTotal,
            'plans_total'    => $plansTotal,
            'domains_total'  => $domainsTotal,
            'recurring_total' => round($recurringTotal, 2),
            'promo'          => $promo,
            'promo_message'  => $promoMessage,
            'discount_amount' => round($discount, 2),
            'subtotal'       => $subtotal,
            'tax_rate'       => $tax['rate'],
            'tax_amount'     => $tax['amount'],
            'tax2_rate'      => $tax['rate2'],
            'tax2_amount'    => $tax['amount2'],
            'tax_name'       => $tax['name'],
            'tax2_name'      => $tax['name2'],
            'tax_total'      => $tax['total'],
            'total'          => $total,
            'savings_total'  => $savingsTotal,
            'formatted'      => [
                'items_total' => $this->pricing->format($itemsTotal, $currency),
                'plans_total' => $this->pricing->format($plansTotal, $currency),
                'domains_total' => $this->pricing->format($domainsTotal, $currency),
                'discount'    => $this->pricing->format($discount, $currency),
                'subtotal'    => $this->pricing->format($subtotal, $currency),
                'tax'         => $this->pricing->format((float) $tax['total'], $currency),
                'total'       => $this->pricing->format($total, $currency),
                'savings'     => $this->pricing->format($savingsTotal, $currency),
            ],
        ];
    }

    /**
     * Price a single cart item.
     *
     * @return array<string,mixed>|null
     */
    public function priceItem(CartItem $item, int $currencyId): ?array
    {
        if ($item->isDomain()) {
            return $this->priceDomainItem($item, $currencyId);
        }

        $product = $this->products->find($item->productId, $currencyId);
        if ($product === null) {
            return null;
        }

        $cycles = $product['pricing']['cycles'] ?? [];
        $cycleKey = $item->billingCycle;
        if ($cycleKey === '' || !isset($cycles[$cycleKey])) {
            // Default to the longest available term (prefer 36 months / triennial).
            $cycleKey = $this->defaultCycleKey($cycles);
        }
        if ($cycleKey === null || !isset($cycles[$cycleKey])) {
            return null;
        }
        $cycle = $cycles[$cycleKey];

        $recurring = (float) $cycle['amount'];
        $setup = (float) $cycle['setup'];
        $months = max(1, (int) ($cycle['months'] ?? 1));

        // Configurable options
        $configGroups = $this->configOptions->forProduct($item->productId, $currencyId);
        [$configLines, $configRecurring, $configSetup] =
            $this->priceConfigSelections($item->configSelections, $configGroups, $cycleKey);

        // Free domain follows WHMCS: eligible only when the product enables a
        // free domain AND the selected billing term is one of its
        // freedomainpaymentterms. Otherwise a chosen domain is a PAID
        // registration that is added to the first payment.
        $fd = $product['free_domain'] ?? ['enabled' => false, 'terms' => [], 'tlds' => []];
        $domainEligible = !empty($fd['enabled']) && in_array($cycleKey, (array) ($fd['terms'] ?? []), true);
        $domainName = (string) $item->domain;
        // The paid-domain charge is resolved SERVER-SIDE from WHMCS domain
        // pricing. The browser sends a domain_price hint, but trusting it would
        // let anyone set their own price, so it is ignored here. A TLD with no
        // configured registration price cannot be invoiced, so the domain is
        // attached to the service without a charge.
        $domainCharge = 0.0;
        if ($domainName !== '' && !$domainEligible) {
            $domainTerms = $this->domainPricing->registrationTerms($domainName, $currencyId);
            $domainCharge = round((float) ($domainTerms[0]['amount'] ?? 0.0), 2);
        }

        $firstPayment = round($recurring + $setup + $configRecurring + $configSetup + $domainCharge, 2);
        // Monthly-equivalent of the whole recurring line (term price / months),
        // shown in the UI even on multi-year terms.
        $monthlyEq = round(($recurring + $configRecurring) / $months, 2);

        // "Regular" anchor price — always based on the MONTHLY plan's price × 1.6,
        // regardless of which term is selected. This keeps the struck-through
        // price constant and makes longer terms show a progressively bigger
        // discount percentage (e.g. monthly = 38% off, triennial = 75% off).
        $monthlyPlanPrice = isset($cycles['monthly']) ? (float) $cycles['monthly']['amount'] : $recurring;
        $anchorMonthly = round($monthlyPlanPrice * 1.6, 2);
        // If the anchor is somehow <= actual (e.g. no monthly cycle exists and
        // long-term is priced higher than expected), fall back to 1.6× of current.
        if ($anchorMonthly <= $monthlyEq) {
            $anchorMonthly = round($monthlyEq * 1.6, 2);
        }
        $savingsTotal = round(($anchorMonthly - $monthlyEq) * $months, 2);
        $savingsPct = $anchorMonthly > 0.0 ? (int) round((1 - ($monthlyEq / $anchorMonthly)) * 100) : 0;
        $curr = $product['pricing']['currency'];

        return [
            'line_id'              => $item->lineId,
            'type'                 => CartItem::TYPE_PRODUCT,
            'is_domain'            => false,
            'product_id'           => $item->productId,
            'name'                 => $product['name'],
            'product_type'         => $product['product_type'] ?? 'other',
            'free_domain'          => $fd,
            'free_domain_eligible' => $domainEligible,
            'specs'                => $product['specs'],
            'domain'               => $domainName,
            'domain_price'         => $domainCharge,
            'domain_is_free'       => $domainName !== '' && $domainEligible,
            'formatted_domain'     => $domainCharge > 0 ? $this->pricing->format($domainCharge, $curr) : '',
            'billing_cycle'        => $cycleKey,
            'billing_cycle_whmcs'  => $this->pricing->whmcsCycleName($cycleKey),
            'billing_cycle_label'  => $cycle['label'],
            'billing_months'       => $months,
            'available_cycles'     => $this->cycleOptions($cycles, $anchorMonthly),
            'recurring'            => round($recurring, 2),
            'setup'                => round($setup, 2),
            'config_recurring'     => round($configRecurring, 2),
            'config_setup'         => round($configSetup, 2),
            'config_options'       => $configLines,
            'first_payment'        => $firstPayment,
            'monthly_eq'           => $monthlyEq,
            'monthly_anchor'       => $anchorMonthly,
            'savings_total'        => $savingsTotal,
            'savings_percent'      => $savingsPct,
            'taxed'                => 1,
            'formatted_recurring'  => $this->pricing->format($recurring + $configRecurring, $curr),
            'formatted_monthly'    => $this->pricing->format($monthlyEq, $curr),
            'formatted_monthly_anchor' => $this->pricing->format($anchorMonthly, $curr),
            'formatted_savings'    => $savingsTotal > 0 ? $this->pricing->format($savingsTotal, $curr) : '',
            'formatted_first'      => $this->pricing->format($firstPayment, $curr),
            'formatted_first_excl_domain' => $this->pricing->format(round($firstPayment - $domainCharge, 2), $curr),
            'formatted_anchor_first' => $this->pricing->format(round($anchorMonthly * $months, 2), $curr),
        ];
    }

    /**
     * Price a standalone domain-registration line.
     *
     * Emits the SAME contract as a product line (name, recurring, setup,
     * first_payment, formatted_*, taxed, ...) plus the keys the existing domain
     * rendering already uses (domain_price, domain_is_free, formatted_domain,
     * formatted_first_excl_domain) so the cart totals, checkout summary and
     * OrderService all keep working without special-casing.
     *
     * Returns null when the TLD no longer has configured pricing, which drops
     * the line rather than pricing it at zero.
     *
     * @return array<string,mixed>|null
     */
    private function priceDomainItem(CartItem $item, int $currencyId): ?array
    {
        $pricing = $this->domainPricing->forDomain($item->domain, $currencyId);
        if ($pricing === null || empty($pricing['register'])) {
            return null;
        }

        $config = $item->domainConfig();
        $currency = $pricing['currency'];
        $register = $pricing['register'];

        // Honour the chosen term, falling back to the shortest configured one.
        $years = $config->registrationPeriod;
        if (!isset($register[$years])) {
            $years = (int) array_key_first($register);
        }
        $amount = (float) $register[$years];
        $months = $years * 12;
        $perYear = round($amount / max(1, $years), 2);

        // --- WHOIS privacy ---------------------------------------------------
        $protection = $pricing['id_protection'];
        $privacyAvailable = (bool) $protection['available'];
        $privacyFree = (bool) $protection['free'];
        $privacyWanted = $config->idProtection && $privacyAvailable;
        // A chargeable privacy addon is billed for every year of the term.
        $privacyPrice = ($privacyWanted && !$privacyFree)
            ? round(((float) $protection['price']) * $years, 2)
            : 0.0;

        $addons = [];
        if ($privacyWanted) {
            $addons[] = [
                'key'       => 'idprotect',
                'name'      => 'WHOIS Privacy Protection',
                'amount'    => $privacyPrice,
                'free'      => $privacyPrice <= 0.0,
                'formatted' => $privacyPrice > 0.0
                    ? $this->pricing->format($privacyPrice, $currency)
                    : 'FREE',
            ];
        }

        $configRecurring = $privacyPrice;
        $firstPayment = round($amount + $configRecurring, 2);

        // What WHMCS should invoice at renewal. Renewal pricing is often higher
        // than a promotional registration price, so prefer the configured renew
        // price for the same term and fall back to register.
        $renewal = (float) ($pricing['renew'][$years] ?? $amount);

        // --- Multi-year saving (real, never fabricated) -----------------------
        $oneYear = (float) ($register[1] ?? 0.0);
        $baseline = $oneYear * $years;
        $savingsTotal = ($oneYear > 0.0 && $baseline > $amount) ? round($baseline - $amount, 2) : 0.0;
        $savingsPercent = ($oneYear > 0.0 && $baseline > $amount)
            ? (int) round((1 - ($amount / $baseline)) * 100)
            : 0;
        $anchorPerYear = $oneYear > 0.0 ? $oneYear : $perYear;

        $periodLabel = $years === 1 ? '1 Year' : $years . ' Years';

        return [
            'line_id'              => $item->lineId,
            'type'                 => CartItem::TYPE_DOMAIN,
            'is_domain'            => true,
            'product_id'           => 0,
            'name'                 => $item->domain,
            'product_type'         => 'domain',
            'free_domain'          => ['enabled' => false, 'terms' => [], 'tlds' => []],
            'free_domain_eligible' => false,
            'specs'                => ['cpu' => '', 'ram' => '', 'storage' => '', 'bandwidth' => '', 'location' => ''],
            'domain'               => $item->domain,
            'tld'                  => (string) $pricing['tld'],

            // Keys the existing domain rendering/checkout code reads. The whole
            // line IS the domain, so domain_price carries the full amount, which
            // also keeps summary plans_total/domains_total correct.
            'domain_price'         => round($amount + $configRecurring, 2),
            'domain_is_free'       => false,
            'formatted_domain'     => $this->pricing->format(round($amount + $configRecurring, 2), $currency),
            'formatted_first_excl_domain' => $this->pricing->format(0.0, $currency),

            // Term, expressed both as domain years and in the generic cycle
            // vocabulary the rest of the cart speaks. tbldomains has no
            // billingcycle column; these exist to satisfy the shared contract.
            'registration_period'  => $years,
            'registration_terms'   => $this->domainPricing->registrationTerms($item->domain, $currencyId),
            'billing_cycle'        => self::DOMAIN_CYCLE_KEYS[$years] ?? 'annually',
            'billing_cycle_whmcs'  => $this->pricing->whmcsCycleName(self::DOMAIN_CYCLE_KEYS[$years] ?? 'annually'),
            'billing_cycle_label'  => $periodLabel,
            'billing_months'       => $months,
            'available_cycles'     => [],

            'recurring'            => round($amount, 2),
            'renewal_amount'       => round($renewal, 2),
            'setup'                => 0.0,
            'config_recurring'     => round($configRecurring, 2),
            'config_setup'         => 0.0,
            // Domain addons are NOT product configurable options: keeping this
            // empty stops OrderService writing tblhostingconfigoptions rows.
            'config_options'       => [],
            'domain_addons'        => $addons,

            // Registration settings carried through to tbldomains / the order.
            'id_protection'        => [
                'requested' => $privacyWanted,
                'available' => $privacyAvailable,
                'free'      => $privacyFree,
                'price'     => $privacyPrice,
                'formatted' => $privacyPrice > 0.0 ? $this->pricing->format($privacyPrice, $currency) : 'FREE',
            ],
            'dns_management'       => $config->dnsManagement,
            'email_forwarding'     => $config->emailForwarding,
            'nameserver_mode'      => $config->nameserverMode,
            'nameservers'          => $config->nameservers,
            'use_billing_contact'  => $config->useBillingContact,
            'registrant_contact'   => $config->contact,

            'first_payment'        => $firstPayment,
            // monthly_* keys keep MONTHLY units so a generic consumer that
            // appends "/mo" is never wrong; per_year is the domain-natural figure.
            'monthly_eq'           => round($amount / max(1, $months), 2),
            'monthly_anchor'       => round($anchorPerYear / 12, 2),
            'per_year'             => $perYear,
            'anchor_per_year'      => $anchorPerYear,
            'savings_total'        => $savingsTotal,
            'savings_percent'      => $savingsPercent,
            'taxed'                => 1,

            'formatted_recurring'  => $this->pricing->format($amount + $configRecurring, $currency),
            'formatted_monthly'    => $this->pricing->format(round($amount / max(1, $months), 2), $currency),
            'formatted_per_year'   => $this->pricing->format($perYear, $currency),
            'formatted_monthly_anchor' => $this->pricing->format(round($anchorPerYear / 12, 2), $currency),
            'formatted_anchor_per_year' => $this->pricing->format($anchorPerYear, $currency),
            'formatted_savings'    => $savingsTotal > 0.0 ? $this->pricing->format($savingsTotal, $currency) : '',
            'formatted_first'      => $this->pricing->format($firstPayment, $currency),
            'formatted_anchor_first' => $this->pricing->format(round($anchorPerYear * $years, 2), $currency),
        ];
    }

    /**
     * Choose the default billing cycle: the longest available term, preferring
     * 36 months (triennially) per business rule, then 24, 12, 6, 3, 1.
     *
     * @param array<string,mixed> $cycles
     */
    private function defaultCycleKey(array $cycles): ?string
    {
        foreach (['triennially', 'biennially', 'annually', 'semiannually', 'quarterly', 'monthly'] as $key) {
            if (isset($cycles[$key])) {
                return $key;
            }
        }
        return array_key_first($cycles) ?: null;
    }

    /**
     * Compact list of selectable cycles for the period dropdown, with the
     * monthly-equivalent price for each.
     *
     * @param array<string,mixed> $cycles
     * @return array<int,array<string,mixed>>
     */
    private function cycleOptions(array $cycles, float $anchorMonthly = 0): array
    {
        $out = [];
        foreach ($cycles as $key => $c) {
            $months = max(1, (int) ($c['months'] ?? 1));
            $meq = round(((float) $c['amount']) / $months, 2);
            $pct = ($anchorMonthly > 0 && $anchorMonthly > $meq)
                ? (int) round((1 - ($meq / $anchorMonthly)) * 100)
                : 0;
            $out[] = [
                'key'          => $key,
                'label'        => $c['label'],
                'months'       => $months,
                'amount'       => (float) $c['amount'],
                'monthly_eq'   => $meq,
                'savings_pct'  => $pct,
                'formatted'    => $c['formatted'] ?? '',
            ];
        }
        return $out;
    }

    /**
     * @param array<int,array{configid:int,optionid:int,qty:int}> $selections
     * @param array<int,array<string,mixed>> $configGroups
     * @return array{0:array<int,array<string,mixed>>,1:float,2:float}
     */
    private function priceConfigSelections(array $selections, array $configGroups, string $cycleKey): array
    {
        // Index options + choices for quick lookup.
        $optionIndex = [];
        foreach ($configGroups as $group) {
            foreach ($group['options'] as $option) {
                $optionIndex[$option['id']] = ['option' => $option, 'group' => $group['name']];
            }
        }

        $lines = [];
        $recurringTotal = 0.0;
        $setupTotal = 0.0;

        foreach ($selections as $sel) {
            $configId = (int) $sel['configid'];
            $optionId = (int) $sel['optionid'];
            $qty = max(1, (int) ($sel['qty'] ?? 1));

            if (!isset($optionIndex[$configId])) {
                continue;
            }
            $option = $optionIndex[$configId]['option'];
            $groupName = $optionIndex[$configId]['group'];

            // Locate the chosen sub-option.
            $choice = null;
            foreach ($option['choices'] as $c) {
                if ($c['id'] === $optionId) {
                    $choice = $c;
                    break;
                }
            }
            if ($choice === null) {
                continue;
            }

            $cycle = $choice['pricing']['cycles'][$cycleKey] ?? null;
            $recurring = $cycle ? (float) $cycle['amount'] : 0.0;
            $setup = $cycle ? (float) $cycle['setup'] : 0.0;

            $multiplier = ((int) $option['type'] === 4) ? $qty : 1;
            $recurring *= $multiplier;
            $setup *= $multiplier;

            $recurringTotal += $recurring;
            $setupTotal += $setup;

            $lines[] = [
                'configid'  => $configId,
                'optionid'  => $optionId,
                'qty'       => $qty,
                'name'      => $choice['name'] . ($multiplier > 1 ? " x{$qty}" : ''),
                'group'     => $groupName,
                'recurring' => round($recurring, 2),
                'setup'     => round($setup, 2),
            ];
        }

        return [$lines, round($recurringTotal, 2), round($setupTotal, 2)];
    }
}
