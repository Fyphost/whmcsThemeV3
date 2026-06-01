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

        foreach ($items as $item) {
            $line = $this->priceItem($item, $currencyId);
            if ($line === null) {
                continue;
            }
            $lineItems[] = $line;
            $productIds[] = $line['product_id'];
            $itemsTotal += (float) $line['first_payment'];
            $recurringTotal += (float) $line['recurring'] + (float) $line['config_recurring'];
        }

        $itemsTotal = round($itemsTotal, 2);

        // --- Promotion -------------------------------------------------------
        $promo = null;
        $discount = 0.0;
        $promoMessage = null;
        if ($promoInput && !empty($promoInput['code'])) {
            $result = $this->promotions->validate((string) $promoInput['code'], $productIds, $itemsTotal);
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

        return [
            'items'          => $lineItems,
            'currency'       => $currency,
            'item_count'     => count($lineItems),
            'items_total'    => $itemsTotal,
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
            'formatted'      => [
                'items_total' => $this->pricing->format($itemsTotal, $currency),
                'discount'    => $this->pricing->format($discount, $currency),
                'subtotal'    => $this->pricing->format($subtotal, $currency),
                'tax'         => $this->pricing->format((float) $tax['total'], $currency),
                'total'       => $this->pricing->format($total, $currency),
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
        if (!isset($cycles[$cycleKey])) {
            // Fall back to the cheapest available cycle.
            $cycleKey = $product['pricing']['from']['key'] ?? array_key_first($cycles);
        }
        if ($cycleKey === null || !isset($cycles[$cycleKey])) {
            return null;
        }
        $cycle = $cycles[$cycleKey];

        $recurring = (float) $cycle['amount'];
        $setup = (float) $cycle['setup'];

        // Configurable options
        $configGroups = $this->configOptions->forProduct($item->productId, $currencyId);
        [$configLines, $configRecurring, $configSetup] =
            $this->priceConfigSelections($item->configSelections, $configGroups, $cycleKey);

        $firstPayment = round($recurring + $setup + $configRecurring + $configSetup, 2);

        return [
            'line_id'              => $item->lineId,
            'product_id'           => $item->productId,
            'name'                 => $product['name'],
            'specs'                => $product['specs'],
            'domain'               => $item->domain,
            'billing_cycle'        => $cycleKey,
            'billing_cycle_whmcs'  => $this->pricing->whmcsCycleName($cycleKey),
            'billing_cycle_label'  => $cycle['label'],
            'billing_months'       => $cycle['months'],
            'recurring'            => round($recurring, 2),
            'setup'                => round($setup, 2),
            'config_recurring'     => round($configRecurring, 2),
            'config_setup'         => round($configSetup, 2),
            'config_options'       => $configLines,
            'first_payment'        => $firstPayment,
            'taxed'                => 1,
            'formatted_recurring'  => $this->pricing->format($recurring + $configRecurring, $product['pricing']['currency']),
            'formatted_first'      => $this->pricing->format($firstPayment, $product['pricing']['currency']),
        ];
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
