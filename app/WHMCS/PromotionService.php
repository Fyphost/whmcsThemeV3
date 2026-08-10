<?php

declare(strict_types=1);

namespace DedicatedCart\WHMCS;

use Throwable;
use WHMCS\Database\Capsule;

/**
 * Validates promotion codes against tblpromotions and computes the discount,
 * honouring expiry, usage limits and product applicability.
 */
final class PromotionService
{
    /**
     * @param array<int,int> $productIds Product ids present in the cart.
     * @param float $subtotal Total of every cart line.
     * @param array<int,array{product_id:int,amount:float}> $lines Per-line
     *        amounts, used to restrict the discount base to the lines a
     *        product-scoped promotion actually applies to. When omitted the
     *        whole subtotal is discountable.
     * @return array{valid:bool,message?:string,id?:int,code?:string,type?:string,value?:float,discount?:float}
     */
    public function validate(
        string $code,
        array $productIds,
        float $subtotal,
        int $currencyId = 0,
        array $lines = []
    ): array {
        $code = trim($code);
        if ($code === '') {
            return ['valid' => false, 'message' => 'Enter a promo code.'];
        }

        try {
            $promo = Capsule::table('tblpromotions')->whereRaw('LOWER(code) = ?', [strtolower($code)])->first();
        } catch (Throwable $e) {
            return ['valid' => false, 'message' => 'Unable to validate promo code.'];
        }

        if (!$promo) {
            return ['valid' => false, 'message' => 'Invalid promo code.'];
        }

        $today = date('Y-m-d');
        if (!empty($promo->startdate) && $promo->startdate !== '0000-00-00' && $promo->startdate > $today) {
            return ['valid' => false, 'message' => 'This promo code is not active yet.'];
        }
        if (!empty($promo->expirationdate) && $promo->expirationdate !== '0000-00-00' && $promo->expirationdate < $today) {
            return ['valid' => false, 'message' => 'This promo code has expired.'];
        }
        if ((int) $promo->maxuses > 0 && (int) $promo->numused >= (int) $promo->maxuses) {
            return ['valid' => false, 'message' => 'This promo code has reached its usage limit.'];
        }

        // Product applicability ("appliesto" is a comma-separated id list).
        $appliesTo = array_filter(array_map('intval', explode(',', (string) $promo->appliesto)));
        if ($appliesTo !== [] && array_intersect($appliesTo, $productIds) === []) {
            return ['valid' => false, 'message' => 'This promo code does not apply to the items in your cart.'];
        }

        // A product-scoped promotion may only discount the lines it applies to,
        // so unrelated items (other products, standalone domain registrations)
        // are excluded from the discount base.
        $base = $subtotal;
        if ($appliesTo !== [] && $lines !== []) {
            $base = 0.0;
            foreach ($lines as $line) {
                if (in_array((int) ($line['product_id'] ?? 0), $appliesTo, true)) {
                    $base += (float) ($line['amount'] ?? 0);
                }
            }
            $base = round(min($base, $subtotal), 2);
        }

        $type = trim((string) $promo->type);
        $rawValue = (string) $promo->value;
        $discount = $this->computeDiscount($type, $rawValue, $base, $currencyId);

        // A recognised discount promo that yields nothing for this order should
        // not silently appear to "do nothing".
        if ($discount <= 0.0) {
            return ['valid' => false, 'message' => 'This promo code gives no discount on the items in your cart.'];
        }

        return [
            'valid'    => true,
            'id'       => (int) $promo->id,
            'code'     => (string) $promo->code,
            'type'     => $type,
            'value'    => (float) $rawValue,
            'discount' => round($discount, 2),
            'recurring' => (int) ($promo->recurring ?? 0) === 1,
        ];
    }

    /**
     * Compute the cart discount for a WHMCS promotion. Handles "Percentage"
     * (single number) and "Fixed Amount" (WHMCS stores this as a per-currency
     * comma-separated list ordered by currency id).
     */
    private function computeDiscount(string $type, string $value, float $subtotal, int $currencyId): float
    {
        // Match leniently: WHMCS uses "Percentage" / "Fixed Amount".
        if (stripos($type, 'percent') !== false) {
            $pct = (float) $value;
            return $pct > 0 ? min($subtotal, round($subtotal * ($pct / 100), 2)) : 0.0;
        }
        if (stripos($type, 'fixed') !== false || $type === '') {
            $amount = $this->fixedAmountForCurrency($value, $currencyId);
            return $amount > 0 ? min($subtotal, $amount) : 0.0;
        }
        // Other WHMCS promo types (Price Override, Free Setup/Domain, etc.) do
        // not map to a simple cart-level monetary discount.
        return 0.0;
    }

    /**
     * Resolve a "Fixed Amount" promo value for the cart currency. WHMCS stores
     * the value as a comma-separated list, one entry per currency in currency-id
     * order; a single value applies to all currencies.
     */
    private function fixedAmountForCurrency(string $value, int $currencyId): float
    {
        $value = trim($value);
        if ($value === '') {
            return 0.0;
        }
        if (!str_contains($value, ',')) {
            return (float) $value;
        }
        $parts = array_map('trim', explode(',', $value));
        if ($currencyId > 0) {
            try {
                $ids = array_map('intval', (array) Capsule::table('tblcurrencies')->orderBy('id')->pluck('id')->all());
                $idx = array_search($currencyId, $ids, true);
                if ($idx !== false && isset($parts[$idx]) && is_numeric($parts[$idx])) {
                    return (float) $parts[$idx];
                }
            } catch (Throwable $e) {
                // fall through to first entry
            }
        }
        return is_numeric($parts[0]) ? (float) $parts[0] : 0.0;
    }
}
