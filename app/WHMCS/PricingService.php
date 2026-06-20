<?php

declare(strict_types=1);

namespace DedicatedCart\WHMCS;

use Throwable;
use WHMCS\Database\Capsule;

/**
 * Pricing + currency resolution from tblpricing / tblcurrencies.
 *
 * WHMCS stores a -1 value for any billing cycle that is disabled. We translate
 * the raw row into a clean structure of available cycles plus a "from" price
 * (the cheapest enabled recurring term) for product cards.
 */
final class PricingService
{
    /** Mapping of WHMCS pricing columns to cycle metadata. */
    private const CYCLES = [
        'monthly'      => ['label' => 'Monthly', 'months' => 1, 'whmcs' => 'Monthly'],
        'quarterly'    => ['label' => 'Quarterly', 'months' => 3, 'whmcs' => 'Quarterly'],
        'semiannually' => ['label' => 'Semi-Annually', 'months' => 6, 'whmcs' => 'Semi-Annually'],
        'annually'     => ['label' => 'Annually', 'months' => 12, 'whmcs' => 'Annually'],
        'biennially'   => ['label' => 'Biennially', 'months' => 24, 'whmcs' => 'Biennially'],
        'triennially'  => ['label' => 'Triennially', 'months' => 36, 'whmcs' => 'Triennially'],
    ];

    /** @var array<int,array<string,mixed>> currency cache */
    private array $currencyCache = [];

    /**
     * @return array<string,mixed>
     */
    public function currency(int $currencyId = 0): array
    {
        $cacheKey = $currencyId;
        if (isset($this->currencyCache[$cacheKey])) {
            return $this->currencyCache[$cacheKey];
        }

        try {
            $row = $currencyId > 0
                ? Capsule::table('tblcurrencies')->where('id', $currencyId)->first()
                : null;
            if (!$row) {
                $row = Capsule::table('tblcurrencies')->where('default', 1)->first()
                    ?? Capsule::table('tblcurrencies')->orderBy('id')->first();
            }
        } catch (Throwable $e) {
            $row = null;
        }

        $currency = $row ? [
            'id'     => (int) $row->id,
            'code'   => (string) $row->code,
            'prefix' => (string) $row->prefix,
            'suffix' => (string) $row->suffix,
            'rate'   => (float) $row->rate,
            'format' => (int) $row->format,
        ] : [
            'id' => 1, 'code' => 'USD', 'prefix' => '$', 'suffix' => '', 'rate' => 1.0, 'format' => 1,
        ];

        return $this->currencyCache[$cacheKey] = $currency;
    }

    /**
     * Build the pricing structure for a product.
     *
     * @return array{currency:array<string,mixed>,cycles:array<string,mixed>,from:?array<string,mixed>}
     */
    public function forProduct(int $productId, int $currencyId = 0): array
    {
        return $this->fromPricingTable('product', $productId, $currencyId);
    }

    /**
     * Pricing for a configurable option sub-choice (type configoptions).
     *
     * @return array{currency:array<string,mixed>,cycles:array<string,mixed>,from:?array<string,mixed>}
     */
    public function forConfigOption(int $subOptionId, int $currencyId = 0): array
    {
        return $this->fromPricingTable('configoptions', $subOptionId, $currencyId);
    }

    /**
     * @return array{currency:array<string,mixed>,cycles:array<string,mixed>,from:?array<string,mixed>}
     */
    private function fromPricingTable(string $type, int $relId, int $currencyId): array
    {
        $currency = $this->currency($currencyId);

        try {
            $row = Capsule::table('tblpricing')
                ->where('type', $type)
                ->where('relid', $relId)
                ->where('currency', $currency['id'])
                ->first();
        } catch (Throwable $e) {
            $row = null;
        }

        $cycles = [];
        $from = null;

        if ($row) {
            foreach (self::CYCLES as $column => $meta) {
                $price = isset($row->{$column}) ? (float) $row->{$column} : -1;
                if ($price < 0) {
                    continue; // disabled cycle
                }
                $setupColumn = $column[0] . 'setupfee';
                $setup = isset($row->{$setupColumn}) ? (float) $row->{$setupColumn} : 0.0;

                $cycle = [
                    'key'        => $column,
                    'whmcs'      => $meta['whmcs'],
                    'label'      => $meta['label'],
                    'months'     => $meta['months'],
                    'amount'     => $price,
                    'setup'      => $setup,
                    'monthly_eq' => $meta['months'] > 0 ? round($price / $meta['months'], 2) : $price,
                    'formatted'  => $this->format($price, $currency),
                ];
                $cycles[$column] = $cycle;

                if ($from === null || $cycle['monthly_eq'] < $from['monthly_eq']) {
                    $from = $cycle;
                }
            }
        }

        return ['currency' => $currency, 'cycles' => $cycles, 'from' => $from];
    }

    /**
     * Format an amount using the currency prefix/suffix.
     *
     * @param array<string,mixed> $currency
     */
    public function format(float $amount, array $currency): string
    {
        return ($currency['prefix'] ?? '') . number_format($amount, 2) . ($currency['suffix'] ?? '');
    }

    /**
     * @return array<string,array{label:string,months:int,whmcs:string}>
     */
    public function cycleDefinitions(): array
    {
        return self::CYCLES;
    }

    public function whmcsCycleName(string $key): string
    {
        return self::CYCLES[$key]['whmcs'] ?? 'Monthly';
    }

    /**
     * Convert an amount between two WHMCS currencies using their stored rates
     * (each rate is units-per-1-unit-of-the-default-currency). Returns the
     * amount rounded to 2 dp. If either currency is unknown the amount is
     * returned unchanged.
     */
    public function convert(float $amount, int $fromCurrencyId, int $toCurrencyId): float
    {
        if ($fromCurrencyId === $toCurrencyId) {
            return round($amount, 2);
        }
        $from = $this->currency($fromCurrencyId);
        $to   = $this->currency($toCurrencyId);
        $fromRate = (float) ($from['rate'] ?? 1.0);
        $toRate   = (float) ($to['rate'] ?? 1.0);
        if ($fromRate <= 0) {
            $fromRate = 1.0;
        }
        if ($toRate <= 0) {
            $toRate = 1.0;
        }
        $inDefault = $amount / $fromRate;
        return round($inDefault * $toRate, 2);
    }

    /**
     * Resolve a currency id from an ISO code (e.g. "USD", "INR"). Returns 0 if
     * the code is unknown so the caller can fall back to the default currency.
     */
    public function currencyIdForCode(string $code): int
    {
        $code = strtoupper(trim($code));
        if ($code === '') {
            return 0;
        }
        try {
            $row = Capsule::table('tblcurrencies')->whereRaw('UPPER(code) = ?', [$code])->first();
            return $row ? (int) $row->id : 0;
        } catch (Throwable $e) {
            return 0;
        }
    }

    /**
     * Normalise an inbound billing-cycle value (WHMCS name, key, or month
     * count) into our internal cycle key. Returns '' when unrecognised so the
     * caller applies the default (longest) term.
     */
    public function normaliseCycle(string $value): string
    {
        $v = strtolower(trim($value));
        $v = str_replace([' ', '-', '_'], '', $v);
        return match ($v) {
            'monthly', '1', '1month', '1mo'                       => 'monthly',
            'quarterly', '3', '3months', 'quarter'                => 'quarterly',
            'semiannually', 'semiannual', '6', '6months'          => 'semiannually',
            'annually', 'annual', 'yearly', '12', '12months', '1year' => 'annually',
            'biennially', 'biennial', '24', '24months', '2year', '2years' => 'biennially',
            'triennially', 'triennial', '36', '36months', '3year', '3years' => 'triennially',
            default => '',
        };
    }
}
