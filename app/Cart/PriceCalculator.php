<?php

declare(strict_types=1);

namespace DedicatedCart\Cart;

use DedicatedCart\WHMCS\ConfigOptionService;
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
    public function __construct(
        private ProductService $products,
        private ConfigOptionService $configOptions,
        private PricingService $pricing,
        private PromotionService $promotions,
        private TaxService $tax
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

        foreach ($items as $item) {
            $line = $this->priceItem($item, $currencyId);
            if ($line === null) {
                continue;
            }
            $lineItems[] = $line;
            $productIds[] = $line['product_id'];
            $itemsTotal += (float) $line['first_payment'];
            $recurringTotal += (float) $line['recurring'] + (float) $line['config_recurring'];
            $savingsItems += (float) ($line['savings_total'] ?? 0);
            $domainsTotal += (float) ($line['domain_price'] ?? 0);
        }

        $itemsTotal = round($itemsTotal, 2);
        $domainsTotal = round($domainsTotal, 2);
        $plansTotal = round($itemsTotal - $domainsTotal, 2);

        // --- Promotion -------------------------------------------------------
        $promo = null;
        $discount = 0.0;
        $promoMessage = null;
        if ($promoInput && !empty($promoInput['code'])) {
            $result = $this->promotions->validate((string) $promoInput['code'], $productIds, $itemsTotal, $currencyId);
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
        $product = $this->products->find($item->productId, $currencyId);
        if ($product === null) {
            return null;
        }

        $cycles = $product['pricing']['cycles'] ?? [];
        $cycleKey = $item->billingCycle;
        if ($cycleKey === '' || !isset($cycles[$cycleKey])) {
            // Default to the longest available term (prefer 36 months / quadrennial).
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
        $domainCharge = ($domainName !== '' && !$domainEligible) ? round((float) $item->domainPrice, 2) : 0.0;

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
     * Choose the default billing cycle: the longest available term, preferring
     * 36 months (quadrennial) per business rule, then 24, 12, 6, 3, 1.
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
