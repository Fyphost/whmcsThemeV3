<?php

declare(strict_types=1);

namespace DedicatedCart\Domain;

use DedicatedCart\WHMCS\DomainPricingService;
use Throwable;

/**
 * Gatekeeper for domain registrations: a domain may only enter the cart once
 * it has passed every check here.
 *
 * The checks run cheapest-first so a bad name never costs a whois lookup:
 *
 *   1. Syntax      - normalise and validate the domain name itself.
 *   2. TLD offered - the extension must have configured pricing in WHMCS,
 *                    otherwise we could not price or register it.
 *   3. Availability- a live whois/availability lookup must report the domain
 *                    as registerable. Taken domains are rejected.
 *   4. Premium     - premium domains are priced by the registry, not by our TLD
 *                    price table, so they are always rejected here. Selling one
 *                    at the standard price would under-charge by design.
 *
 * A lookup that cannot be completed (upstream down/timeout) is reported as
 * "unverified" rather than silently treated as available - we never add a
 * domain we could not confirm.
 */
final class DomainVerifier
{
    public const REASON_OK = 'ok';
    public const REASON_INVALID = 'invalid';
    public const REASON_UNSUPPORTED_TLD = 'unsupported_tld';
    public const REASON_TAKEN = 'taken';
    public const REASON_PREMIUM = 'premium';
    public const REASON_UNVERIFIED = 'unverified';

    public function __construct(
        private DomainSearchService $search,
        private DomainPricingService $pricing
    ) {
    }

    /**
     * Strip anything a customer might paste around a domain name.
     */
    public function normalise(string $domain): string
    {
        $domain = strtolower(trim($domain));
        $domain = (string) preg_replace('#^[a-z]+://#', '', $domain);
        $domain = explode('/', $domain)[0];
        $domain = explode('?', $domain)[0];
        $domain = explode('@', $domain)[0];
        $domain = (string) preg_replace('/^www\./', '', $domain);
        $domain = trim($domain, ". \t\n\r\0\x0B");
        return $domain;
    }

    /**
     * Each label: 1-63 chars, alphanumeric or hyphen, not starting/ending with
     * a hyphen. Internal double hyphens are allowed so punycode/IDN names
     * ("xn--80ak6aa92e.com") are accepted; the final label must be alphabetic
     * or itself punycode.
     */
    public function isValidName(string $domain): bool
    {
        return (bool) preg_match(
            '/^(?=.{4,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+(?:[a-z]{2,63}|xn--[a-z0-9-]{2,59})$/',
            $domain
        );
    }

    /**
     * Run every check for one domain.
     *
     * @return array{
     *     domain:string, tld:string, ok:bool, available:bool, premium:bool,
     *     reason:string, message:string, pricing:array<string,mixed>|null,
     *     terms:array<int,array<string,mixed>>
     * }
     */
    public function verify(string $domain, int $currencyId = 0): array
    {
        $name = $this->normalise($domain);

        if (!$this->isValidName($name)) {
            return $this->result($name, '', false, false, false, self::REASON_INVALID, '"' . ($name !== '' ? $name : $domain) . '" is not a valid domain name.');
        }

        // --- 2. Is the extension something we actually sell? -----------------
        $tld = $this->pricing->tldFor($name, $currencyId);
        $tldPricing = $tld !== '' ? $this->pricing->forTld($tld, $currencyId) : null;
        if ($tldPricing === null) {
            return $this->result(
                $name,
                $tld,
                false,
                false,
                false,
                self::REASON_UNSUPPORTED_TLD,
                'We do not currently offer .' . ($tld !== '' ? $tld : 'that extension') . ' registrations.'
            );
        }

        $terms = $this->pricing->registrationTerms($name, $currencyId);

        // --- 3. Live availability lookup ------------------------------------
        try {
            $lookup = $this->search->lookup($name);
        } catch (Throwable $e) {
            return $this->result(
                $name,
                $tld,
                false,
                false,
                false,
                self::REASON_UNVERIFIED,
                'We could not check availability for ' . $name . ' right now. Please try again.',
                $tldPricing,
                $terms
            );
        }

        $available = (bool) ($lookup['available'] ?? false);
        $premium = (bool) ($lookup['premium'] ?? false);

        if (!$available) {
            return $this->result($name, $tld, false, false, $premium, self::REASON_TAKEN, $name . ' is already registered.', $tldPricing, $terms);
        }

        // --- 4. Premium names are priced by the registry, not by us -----------
        if ($premium) {
            return $this->result(
                $name,
                $tld,
                false,
                true,
                true,
                self::REASON_PREMIUM,
                $name . ' is a premium domain, which we cannot price automatically. Please contact us to register it.',
                $tldPricing,
                $terms
            );
        }

        if ($terms === []) {
            return $this->result($name, $tld, false, true, $premium, self::REASON_UNSUPPORTED_TLD, 'We do not have a registration price configured for .' . $tld . '.', $tldPricing, $terms);
        }

        return $this->result($name, $tld, true, true, $premium, self::REASON_OK, $name . ' is available.', $tldPricing, $terms);
    }

    /**
     * @param array<string,mixed>|null $pricing
     * @param array<int,array<string,mixed>> $terms
     * @return array<string,mixed>
     */
    private function result(
        string $domain,
        string $tld,
        bool $ok,
        bool $available,
        bool $premium,
        string $reason,
        string $message,
        ?array $pricing = null,
        array $terms = []
    ): array {
        return [
            'domain'    => $domain,
            'tld'       => $tld,
            'ok'        => $ok,
            'available' => $available,
            'premium'   => $premium,
            'reason'    => $reason,
            'message'   => $message,
            'pricing'   => $pricing,
            'terms'     => $terms,
        ];
    }
}
