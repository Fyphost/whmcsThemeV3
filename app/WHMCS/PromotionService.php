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
     * @return array{valid:bool,message?:string,id?:int,code?:string,type?:string,value?:float,discount?:float}
     */
    public function validate(string $code, array $productIds, float $subtotal): array
    {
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

        $type = (string) $promo->type;
        $value = (float) $promo->value;
        $discount = $this->computeDiscount($type, $value, $subtotal);

        return [
            'valid'    => true,
            'id'       => (int) $promo->id,
            'code'     => (string) $promo->code,
            'type'     => $type,
            'value'    => $value,
            'discount' => round($discount, 2),
            'recurring' => (int) ($promo->recurring ?? 0) === 1,
        ];
    }

    private function computeDiscount(string $type, float $value, float $subtotal): float
    {
        return match ($type) {
            'Percentage'   => min($subtotal, $subtotal * ($value / 100)),
            'Fixed Amount' => min($subtotal, $value),
            default        => 0.0,
        };
    }
}
