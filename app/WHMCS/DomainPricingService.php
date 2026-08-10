<?php

declare(strict_types=1);

namespace DedicatedCart\WHMCS;

use Throwable;
use WHMCS\Database\Capsule;

use function DedicatedCart\Support\config;
use function DedicatedCart\Support\logger;

/**
 * Domain (TLD) pricing resolved from the WHMCS installation.
 *
 * Unlike product pricing, WHMCS does NOT store domain terms in readable
 * columns: the ten registration periods are packed into the generic
 * tblpricing cycle columns. That packing is an internal convention which has
 * shifted between releases, so by default this service reads pricing through
 * WHMCS's own documented GetTLDPricing API, invoked IN-PROCESS via localAPI()
 * (no HTTP request, no credentials, same database) - it is the only
 * version-stable way to get correct domain prices.
 *
 * Set DOMAIN_PRICING_SOURCE=db to force the direct-SQL reader instead. That
 * path implements the documented column convention and is kept as a fallback
 * for installs where localAPI is unavailable.
 *
 * Output shape for a TLD:
 *   [
 *     'tld'      => 'com',
 *     'currency' => [id, code, prefix, suffix, rate, format],
 *     'register' => [1 => 999.00, 2 => 1899.00, ...],   // years => price
 *     'renew'    => [1 => 999.00, ...],
 *     'addons'   => ['dns' => bool, 'email' => bool, 'idprotect' => bool],
 *     'id_protection' => ['available' => bool, 'price' => float, 'free' => bool],
 *   ]
 */
final class DomainPricingService
{
    /** WHMCS supports registration periods of 1-10 years. */
    public const MAX_YEARS = 10;

    /**
     * Direct-SQL fallback mapping. WHMCS packs the ten domain registration
     * terms into tblpricing's generic cycle columns: years 1-5 live in the
     * setup-fee columns and years 6-10 in the recurring columns.
     */
    private const YEAR_COLUMNS = [
        1  => 'msetupfee',
        2  => 'qsetupfee',
        3  => 'ssetupfee',
        4  => 'asetupfee',
        5  => 'bsetupfee',
        6  => 'monthly',
        7  => 'quarterly',
        8  => 'semiannually',
        9  => 'annually',
        10 => 'biennially',
    ];

    /** Direct-SQL fallback mapping for the three domain addons. */
    private const ADDON_COLUMNS = [
        'dns'       => 'msetupfee',
        'email'     => 'qsetupfee',
        'idprotect' => 'ssetupfee',
    ];

    /** @var array<int,array<string,array<string,mixed>>> currencyId => tld => pricing */
    private array $cache = [];

    /** @var array<string,string> tld => registrar module */
    private array $registrarCache = [];

    public function __construct(private PricingService $pricing)
    {
    }

    /**
     * Extract the TLD (without a leading dot) from a domain name. Handles
     * multi-label suffixes such as "co.uk" by matching against the TLDs that
     * are actually configured in WHMCS, longest suffix first.
     */
    public function tldFor(string $domain, int $currencyId = 0): string
    {
        $domain = strtolower(trim($domain, ". \t\n\r\0\x0B"));
        if ($domain === '' || !str_contains($domain, '.')) {
            return '';
        }

        $configured = $this->load($currencyId);
        $labels = explode('.', $domain);

        // Try the longest possible suffix first: a.b.co.uk -> b.co.uk, co.uk, uk
        for ($i = 1, $count = count($labels); $i < $count; $i++) {
            $candidate = implode('.', array_slice($labels, $i));
            if (isset($configured[$candidate])) {
                return $candidate;
            }
        }

        // Nothing configured matched - fall back to the last label so callers
        // can still report "TLD not offered" with a sensible value.
        return (string) end($labels);
    }

    /**
     * Pricing for a full domain name.
     *
     * @return array<string,mixed>|null Null when the TLD is not offered.
     */
    public function forDomain(string $domain, int $currencyId = 0): ?array
    {
        $tld = $this->tldFor($domain, $currencyId);
        return $tld === '' ? null : $this->forTld($tld, $currencyId);
    }

    /**
     * @return array<string,mixed>|null Null when the TLD has no configured price.
     */
    public function forTld(string $tld, int $currencyId = 0): ?array
    {
        $tld = ltrim(strtolower(trim($tld)), '.');
        if ($tld === '') {
            return null;
        }
        return $this->load($currencyId)[$tld] ?? null;
    }

    /**
     * The registrar module configured for a TLD (tbldomainpricing.autoreg).
     *
     * WHMCS resolves which registrar to call from tbldomains.registrar, so this
     * must be written when the domain record is created or the domain will sit
     * in Pending with no registrar to hand it to.
     */
    public function registrarFor(string $tld): string
    {
        $tld = ltrim(strtolower(trim($tld)), '.');
        if ($tld === '') {
            return '';
        }

        if (!array_key_exists($tld, $this->registrarCache)) {
            try {
                $row = Capsule::table('tbldomainpricing')
                    ->where('extension', '.' . $tld)
                    ->orWhere('extension', $tld)
                    ->first();
                $this->registrarCache[$tld] = $row ? trim((string) ($row->autoreg ?? '')) : '';
            } catch (Throwable $e) {
                $this->registrarCache[$tld] = '';
            }
        }

        return $this->registrarCache[$tld];
    }

    /**
     * Registration terms available for a domain, cheapest-per-year first.
     *
     * @return array<int,array{years:int,label:string,amount:float,per_year:float,savings_percent:int,formatted:string,formatted_per_year:string}>
     */
    public function registrationTerms(string $domain, int $currencyId = 0): array
    {
        $pricing = $this->forDomain($domain, $currencyId);
        if ($pricing === null || $pricing['register'] === []) {
            return [];
        }

        $currency = $pricing['currency'];
        $register = $pricing['register'];
        $oneYear = (float) ($register[1] ?? 0.0);

        $terms = [];
        foreach ($register as $years => $amount) {
            $years = (int) $years;
            $amount = (float) $amount;
            $perYear = round($amount / max(1, $years), 2);

            // Genuine multi-year saving: the term price versus paying the
            // 1-year rate every year. Never fabricated.
            $baseline = $oneYear * $years;
            $savings = ($oneYear > 0 && $baseline > $amount)
                ? (int) round((1 - ($amount / $baseline)) * 100)
                : 0;

            $terms[] = [
                'years'              => $years,
                'label'              => $years === 1 ? '1 Year' : $years . ' Years',
                'amount'             => $amount,
                'per_year'           => $perYear,
                'savings_percent'    => $savings,
                'formatted'          => $this->pricing->format($amount, $currency),
                'formatted_per_year' => $this->pricing->format($perYear, $currency),
            ];
        }

        return $terms;
    }

    /**
     * Load + cache the full TLD pricing map for a currency.
     *
     * @return array<string,array<string,mixed>>
     */
    private function load(int $currencyId): array
    {
        $currency = $this->pricing->currency($currencyId);
        $id = (int) $currency['id'];

        if (isset($this->cache[$id])) {
            return $this->cache[$id];
        }

        $source = strtolower((string) config('domain.pricing_source', 'api'));
        $map = $source === 'db'
            ? $this->loadFromDatabase($currency)
            : $this->loadFromApi($currency);

        // If the preferred source produced nothing (localAPI unavailable, or an
        // empty TLD table) try the other one before giving up.
        if ($map === []) {
            $map = $source === 'db'
                ? $this->loadFromApi($currency)
                : $this->loadFromDatabase($currency);
        }

        return $this->cache[$id] = $map;
    }

    /**
     * Preferred path: WHMCS's own GetTLDPricing, called in-process.
     *
     * @param array<string,mixed> $currency
     * @return array<string,array<string,mixed>>
     */
    private function loadFromApi(array $currency): array
    {
        if (!function_exists('localAPI')) {
            return [];
        }

        try {
            $response = localAPI('GetTLDPricing', ['currencyid' => (int) $currency['id']]);
        } catch (Throwable $e) {
            logger('GetTLDPricing failed', ['error' => $e->getMessage()], 'error');
            return [];
        }

        if (!is_array($response)
            || ($response['result'] ?? '') !== 'success'
            || !is_array($response['pricing'] ?? null)) {
            logger('GetTLDPricing returned no pricing', [
                'result'  => is_array($response) ? ($response['result'] ?? '') : 'invalid',
                'message' => is_array($response) ? ($response['message'] ?? '') : '',
            ], 'debug');
            return [];
        }

        // GetTLDPricing reports addon AVAILABILITY but not addon price, so when
        // privacy is chargeable the price still has to come from the database.
        $addonPrices = $this->privacyIsFree() ? [] : $this->idProtectionPrices($currency);

        $map = [];
        foreach ($response['pricing'] as $key => $row) {
            if (!is_array($row)) {
                continue;
            }
            $tld = ltrim(strtolower((string) ($row['tld'] ?? $key)), '.');
            if ($tld === '') {
                continue;
            }

            $register = $this->numericYearMap($row['register'] ?? []);
            if ($register === []) {
                continue; // no sellable registration term
            }

            $addons = is_array($row['addons'] ?? null) ? $row['addons'] : [];
            $map[$tld] = $this->shape(
                $tld,
                $currency,
                $register,
                $this->numericYearMap($row['renew'] ?? []),
                [
                    'dns'       => (bool) ($addons['dns'] ?? false),
                    'email'     => (bool) ($addons['email'] ?? false),
                    'idprotect' => (bool) ($addons['idprotect'] ?? false),
                ],
                $addonPrices[$tld] ?? null
            );
        }

        return $map;
    }

    /**
     * ID-protection price per TLD, read from tblpricing (type domainaddons).
     * Only needed when privacy is chargeable.
     *
     * @param array<string,mixed> $currency
     * @return array<string,float> tld => price
     */
    private function idProtectionPrices(array $currency): array
    {
        try {
            $rows = Capsule::table('tbldomainpricing as dp')
                ->join('tblpricing as p', function ($join) use ($currency) {
                    $join->on('p.relid', '=', 'dp.id')
                        ->where('p.type', '=', 'domainaddons')
                        ->where('p.currency', '=', (int) $currency['id']);
                })
                ->get(['dp.extension', 'p.' . self::ADDON_COLUMNS['idprotect'] . ' as idprotect']);
        } catch (Throwable $e) {
            return [];
        }

        $prices = [];
        foreach ($rows as $row) {
            $tld = ltrim(strtolower((string) $row->extension), '.');
            $price = (float) ($row->idprotect ?? -1);
            if ($tld !== '' && $price >= 0) {
                $prices[$tld] = round($price, 2);
            }
        }
        return $prices;
    }

    /**
     * Fallback path: read tbldomainpricing + tblpricing directly.
     *
     * @param array<string,mixed> $currency
     * @return array<string,array<string,mixed>>
     */
    private function loadFromDatabase(array $currency): array
    {
        try {
            $tlds = Capsule::table('tbldomainpricing')->orderBy('order')->get();
        } catch (Throwable $e) {
            logger('Domain pricing table unavailable', ['error' => $e->getMessage()], 'error');
            return [];
        }

        if ($tlds->isEmpty()) {
            return [];
        }

        $relIds = [];
        foreach ($tlds as $row) {
            $relIds[] = (int) $row->id;
        }

        try {
            $priceRows = Capsule::table('tblpricing')
                ->whereIn('type', ['domainregister', 'domainrenew', 'domainaddons'])
                ->whereIn('relid', $relIds)
                ->where('currency', (int) $currency['id'])
                ->get();
        } catch (Throwable $e) {
            return [];
        }

        // relid => type => row
        $prices = [];
        foreach ($priceRows as $row) {
            $prices[(int) $row->relid][(string) $row->type] = $row;
        }

        $map = [];
        foreach ($tlds as $row) {
            $relId = (int) $row->id;
            $tld = ltrim(strtolower((string) $row->extension), '.');
            if ($tld === '') {
                continue;
            }

            $register = $this->yearsFromRow($prices[$relId]['domainregister'] ?? null);
            if ($register === []) {
                // No configured registration price -> not sellable.
                continue;
            }

            $addonRow = $prices[$relId]['domainaddons'] ?? null;
            $idProtectPrice = null;
            if ($addonRow !== null) {
                $column = self::ADDON_COLUMNS['idprotect'];
                $raw = isset($addonRow->{$column}) ? (float) $addonRow->{$column} : -1.0;
                $idProtectPrice = $raw >= 0 ? $raw : null;
            }

            $map[$tld] = $this->shape(
                $tld,
                $currency,
                $register,
                $this->yearsFromRow($prices[$relId]['domainrenew'] ?? null),
                [
                    'dns'       => (int) ($row->dnsmanagement ?? 0) === 1,
                    'email'     => (int) ($row->emailforwarding ?? 0) === 1,
                    'idprotect' => (int) ($row->idprotection ?? 0) === 1,
                ],
                $idProtectPrice
            );
        }

        return $map;
    }

    /**
     * Normalise a {years: price} map coming back from the API.
     *
     * @param mixed $raw
     * @return array<int,float>
     */
    private function numericYearMap($raw): array
    {
        if (!is_array($raw)) {
            return [];
        }

        $out = [];
        foreach ($raw as $years => $price) {
            $years = (int) $years;
            if ($years < 1 || $years > self::MAX_YEARS || !is_numeric($price)) {
                continue;
            }
            $price = (float) $price;
            // WHMCS marks a disabled term with -1, but an un-filled term is
            // simply left at 0.00. Neither is a price we can sell at, so both
            // are treated as "term not offered" rather than "free".
            if ($price <= 0) {
                continue;
            }
            $out[$years] = round($price, 2);
        }
        ksort($out);
        return $out;
    }

    /**
     * Unpack the ten year columns from a tblpricing row.
     *
     * @return array<int,float>
     */
    private function yearsFromRow(?object $row): array
    {
        if ($row === null) {
            return [];
        }

        $out = [];
        foreach (self::YEAR_COLUMNS as $years => $column) {
            if (!isset($row->{$column})) {
                continue;
            }
            $price = (float) $row->{$column};
            // -1 = explicitly disabled, 0.00 = never configured. A domain can
            // never be sold at zero, so both mean "term not offered".
            if ($price <= 0) {
                continue;
            }
            $out[$years] = round($price, 2);
        }
        ksort($out);
        return $out;
    }

    /**
     * @param array<string,mixed> $currency
     * @param array<int,float> $register
     * @param array<int,float> $renew
     * @param array{dns:bool,email:bool,idprotect:bool} $addons
     * @return array<string,mixed>
     */
    private function shape(
        string $tld,
        array $currency,
        array $register,
        array $renew,
        array $addons,
        ?float $idProtectPrice
    ): array {
        $configuredFree = $this->privacyIsFree();

        if ($configuredFree) {
            $price = 0.0;
            $free = true;
        } elseif ($idProtectPrice === null) {
            // Privacy is meant to be chargeable but we could not resolve a
            // price. Rather than silently giving it away (or guessing), the
            // addon is withdrawn for this TLD.
            return [
                'tld'      => $tld,
                'currency' => $currency,
                'register' => $register,
                'renew'    => $renew,
                'addons'   => $addons,
                'id_protection' => ['available' => false, 'price' => 0.0, 'free' => false],
            ];
        } else {
            $price = round($idProtectPrice, 2);
            $free = $price <= 0.0;
        }

        return [
            'tld'      => $tld,
            'currency' => $currency,
            'register' => $register,
            'renew'    => $renew,
            'addons'   => $addons,
            'id_protection' => [
                'available' => $addons['idprotect'],
                'price'     => $price,
                'free'      => $free,
            ],
        ];
    }

    /**
     * WHOIS privacy is offered free of charge by default (DOMAIN_FREE_PRIVACY).
     */
    public function privacyIsFree(): bool
    {
        return (bool) config('domain.free_privacy', true);
    }
}
