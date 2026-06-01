<?php

declare(strict_types=1);

namespace DedicatedCart\WHMCS;

use Throwable;
use WHMCS\Database\Capsule;

/**
 * Computes tax for a cart using the WHMCS tax rules in tbltax, matched against
 * the client's country/state. Supports WHMCS level 1 + level 2 (optionally
 * compound) tax. Mirrors WHMCS's "tax enabled" behaviour - if tax is disabled
 * in setup, zero is returned.
 */
final class TaxService
{
    /**
     * @return array{rate:float,amount:float,rate2:float,amount2:float,total:float,name:string,name2:string}
     */
    public function calculate(float $taxableAmount, string $country, string $state): array
    {
        $empty = [
            'rate' => 0.0, 'amount' => 0.0, 'rate2' => 0.0, 'amount2' => 0.0,
            'total' => 0.0, 'name' => '', 'name2' => '',
        ];

        if ($taxableAmount <= 0 || !$this->taxEnabled()) {
            return $empty;
        }

        $level1 = $this->matchRule(1, $country, $state);
        if ($level1 === null) {
            return $empty;
        }

        $rate1 = (float) $level1->taxrate;
        $amount1 = round($taxableAmount * ($rate1 / 100), 2);

        $rate2 = 0.0;
        $amount2 = 0.0;
        $name2 = '';
        $level2 = $this->matchRule(2, $country, $state);
        if ($level2 !== null) {
            $rate2 = (float) $level2->taxrate;
            $base = $this->compoundTax() ? ($taxableAmount + $amount1) : $taxableAmount;
            $amount2 = round($base * ($rate2 / 100), 2);
            $name2 = (string) $level2->name;
        }

        return [
            'rate'    => $rate1,
            'amount'  => $amount1,
            'rate2'   => $rate2,
            'amount2' => $amount2,
            'total'   => round($amount1 + $amount2, 2),
            'name'    => (string) $level1->name,
            'name2'   => $name2,
        ];
    }

    private function matchRule(int $level, string $country, string $state): ?object
    {
        try {
            $query = Capsule::table('tbltax')->where('level', $level);

            // Most specific first: country + state, then country, then catch-all.
            $rule = (clone $query)
                ->where('country', $country)
                ->whereRaw('LOWER(state) = ?', [strtolower($state)])
                ->first();
            if ($rule) {
                return $rule;
            }

            $rule = (clone $query)
                ->where('country', $country)
                ->where(function ($q) {
                    $q->whereNull('state')->orWhere('state', '');
                })
                ->first();
            if ($rule) {
                return $rule;
            }

            return (clone $query)
                ->where(function ($q) {
                    $q->whereNull('country')->orWhere('country', '');
                })
                ->first();
        } catch (Throwable $e) {
            return null;
        }
    }

    private function taxEnabled(): bool
    {
        return $this->setting('TaxEnabled') === 'on';
    }

    private function compoundTax(): bool
    {
        return $this->setting('TaxL2Compound') === 'on';
    }

    private function setting(string $name): string
    {
        try {
            $row = Capsule::table('tblconfiguration')->where('setting', $name)->first();
            return $row ? (string) $row->value : '';
        } catch (Throwable $e) {
            return '';
        }
    }
}
