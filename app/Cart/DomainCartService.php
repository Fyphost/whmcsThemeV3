<?php

declare(strict_types=1);

namespace DedicatedCart\Cart;

use DedicatedCart\Domain\DomainVerifier;
use DedicatedCart\WHMCS\DomainPricingService;

use function DedicatedCart\Support\config;

/**
 * Puts verified domain registrations into the cart.
 *
 * Every domain passes through DomainVerifier first, so a name that is invalid,
 * on an extension we do not sell, already registered, or that we could not
 * check, never reaches the cart. Callers receive a per-domain outcome so the UI
 * can tell the customer exactly what happened to each name.
 *
 * Batch size is capped: each domain costs one upstream whois lookup (up to 15s
 * each), so an unbounded link like ?domain=a&domain=b&...x50 would otherwise
 * hang the request. Extra names beyond the cap are reported, not silently lost.
 */
final class DomainCartService
{
    public function __construct(
        private CartManager $cart,
        private DomainVerifier $verifier,
        private DomainPricingService $pricing
    ) {
    }

    /**
     * How many domains one request may verify.
     */
    public function maxPerRequest(): int
    {
        return max(1, (int) config('domain.max_per_request', 10));
    }

    /**
     * How many domain lines the cart may hold in total.
     */
    public function maxInCart(): int
    {
        return max(1, (int) config('domain.max_in_cart', 20));
    }

    /**
     * Total seconds one request may spend on upstream whois lookups.
     */
    public function lookupBudgetSeconds(): int
    {
        return max(5, (int) config('domain.lookup_budget_seconds', 45));
    }

    /**
     * Verify and add a batch of domains.
     *
     * Domains already in the cart keep their existing configuration - a link is
     * merged into the cart, never used to wipe it, so re-opening a link cannot
     * discard settings the customer has since chosen or remove domains they
     * added by hand.
     *
     * @param array<int,string> $domains
     * @return array{
     *     added:array<int,array<string,mixed>>,
     *     existing:array<int,string>,
     *     rejected:array<int,array<string,mixed>>,
     *     skipped:array<int,string>,
     *     over_limit:array<int,string>
     * }
     */
    public function addMany(array $domains, ?DomainConfig $defaults = null): array
    {
        $currencyId = $this->cart->currencyId();
        $inherited = $this->cart->domainSettings();

        // De-duplicate up front so the cap counts real work.
        $queue = [];
        foreach ($domains as $domain) {
            $name = $this->verifier->normalise((string) $domain);
            if ($name !== '' && !in_array($name, $queue, true)) {
                $queue[] = $name;
            }
        }

        // Names already present cost nothing and are reported separately.
        $existing = [];
        $pending = [];
        foreach ($queue as $name) {
            if ($this->cart->hasDomain($name)) {
                $existing[] = $name;
            } else {
                $pending[] = $name;
            }
        }

        $limit = $this->maxPerRequest();
        $skipped = array_slice($pending, $limit);
        $pending = array_slice($pending, 0, $limit);

        $added = [];
        $rejected = [];
        $overLimit = [];
        $roomLeft = $this->maxInCart() - count($this->cart->domainItems());
        $freeDomains = $this->cart->productDomainNames();

        $deadline = microtime(true) + $this->lookupBudgetSeconds();

        foreach ($pending as $name) {
            if ($roomLeft <= 0) {
                $overLimit[] = $name;
                continue;
            }

            // A name already included free with a plan must not also be sold.
            if (in_array($name, $freeDomains, true)) {
                $rejected[] = [
                    'domain'  => $name,
                    'reason'  => 'already_included',
                    'message' => $name . ' is already included free with your plan, so there is nothing to pay for it.',
                ];
                continue;
            }

            // Stop spending upstream time once the request budget is used up.
            if (microtime(true) >= $deadline) {
                $skipped[] = $name;
                continue;
            }

            $verdict = $this->verifier->verify($name, $currencyId);
            if (!$verdict['ok']) {
                $rejected[] = [
                    'domain'  => $verdict['domain'],
                    'reason'  => $verdict['reason'],
                    'message' => $verdict['message'],
                ];
                continue;
            }

            // New domains inherit the cart's existing nameserver/registrant
            // choices so one order never mixes two different sets.
            $config = $this->defaultConfig($verdict, $defaults, $inherited);
            $lineId = $this->cart->addDomain($verdict['domain'], $config);
            $roomLeft--;

            $added[] = [
                'domain'  => $verdict['domain'],
                'line_id' => $lineId,
                'tld'     => $verdict['tld'],
                'terms'   => $verdict['terms'],
            ];
        }

        return [
            'added'      => $added,
            'existing'   => $existing,
            'rejected'   => $rejected,
            'skipped'    => array_values($skipped),
            'over_limit' => $overLimit,
        ];
    }

    /**
     * Verify and add a single domain.
     *
     * @return array{ok:bool,domain:string,message:string,reason:string,line_id:?string}
     */
    public function addOne(string $domain, ?DomainConfig $defaults = null): array
    {
        $name = $this->verifier->normalise($domain);

        if ($this->cart->hasDomain($name)) {
            return [
                'ok'      => true,
                'domain'  => $name,
                'message' => $name . ' is already in your cart.',
                'reason'  => DomainVerifier::REASON_OK,
                'line_id' => $this->cart->domainLine($name)?->lineId,
            ];
        }

        if (count($this->cart->domainItems()) >= $this->maxInCart()) {
            return [
                'ok'      => false,
                'domain'  => $name,
                'message' => 'You can register up to ' . $this->maxInCart() . ' domains per order.',
                'reason'  => 'limit',
                'line_id' => null,
            ];
        }

        if (in_array($name, $this->cart->productDomainNames(), true)) {
            return [
                'ok'      => false,
                'domain'  => $name,
                'message' => $name . ' is already included free with your plan.',
                'reason'  => 'already_included',
                'line_id' => null,
            ];
        }

        $verdict = $this->verifier->verify($name, $this->cart->currencyId());
        if (!$verdict['ok']) {
            return [
                'ok'      => false,
                'domain'  => $verdict['domain'],
                'message' => $verdict['message'],
                'reason'  => $verdict['reason'],
                'line_id' => null,
            ];
        }

        $lineId = $this->cart->addDomain(
            $verdict['domain'],
            $this->defaultConfig($verdict, $defaults, $this->cart->domainSettings())
        );

        return [
            'ok'      => true,
            'domain'  => $verdict['domain'],
            'message' => $verdict['domain'] . ' added to your cart.',
            'reason'  => DomainVerifier::REASON_OK,
            'line_id' => $lineId,
        ];
    }

    /**
     * Build the initial settings for a newly added domain.
     *
     * The requested term is clamped to one the TLD actually offers. Free WHOIS
     * privacy is pre-selected where the extension supports it, unless the
     * caller explicitly opted out (e.g. `?privacy=0` on the link).
     *
     * @param array<string,mixed> $verdict
     * @param DomainConfig|null $defaults Explicit request defaults, if any.
     * @param DomainConfig|null $inherited Settings already chosen in this cart.
     */
    private function defaultConfig(
        array $verdict,
        ?DomainConfig $defaults,
        ?DomainConfig $inherited = null
    ): DomainConfig {
        $base = $defaults ?? $inherited ?? new DomainConfig();
        // Nameservers and the registrant are order-level in WHMCS, so a new line
        // always adopts whatever the cart is already using.
        $shared = $inherited ?? $base;

        $available = [];
        foreach (($verdict['terms'] ?? []) as $term) {
            $available[] = (int) $term['years'];
        }

        $years = $base->registrationPeriod;
        if ($available !== [] && !in_array($years, $available, true)) {
            $years = (int) min($available);
        }

        $protection = $verdict['pricing']['id_protection'] ?? ['available' => false, 'free' => false];
        $privacyAvailable = (bool) ($protection['available'] ?? false);

        // Privacy is pre-selected only when it is available AND the caller did
        // not opt out. An explicit opt-out is always respected, free or not.
        $wantsPrivacy = $privacyAvailable && $base->idProtection;

        return new DomainConfig(
            $years,
            $wantsPrivacy,
            $base->dnsManagement,
            $base->emailForwarding,
            $shared->nameserverMode,
            $shared->nameservers,
            $shared->useBillingContact,
            $shared->contact
        );
    }

    /**
     * A human summary of a batch result, suitable for a flash message.
     *
     * @param array<string,mixed> $result
     */
    public function summarise(array $result): string
    {
        $parts = [];

        $added = $result['added'] ?? [];
        $addedCount = count($added);
        if ($addedCount === 1) {
            $parts[] = $added[0]['domain'] . ' is available and was added to your cart.';
        } elseif ($addedCount > 1) {
            $parts[] = $addedCount . ' domains are available and were added to your cart.';
        }

        $existing = $result['existing'] ?? [];
        if ($existing !== []) {
            $parts[] = (count($existing) === 1 ? $existing[0] . ' was' : implode(', ', $existing) . ' were')
                . ' already in your cart.';
        }

        foreach (($result['rejected'] ?? []) as $rejection) {
            $parts[] = $rejection['message'];
        }

        if (($result['over_limit'] ?? []) !== []) {
            $parts[] = 'We could not add ' . implode(', ', $result['over_limit'])
                . ' — an order can hold at most ' . $this->maxInCart() . ' domains.';
        }

        if (($result['skipped'] ?? []) !== []) {
            $parts[] = 'We did not get to check ' . implode(', ', $result['skipped'])
                . '. Please search for them again.';
        }

        return implode(' ', $parts);
    }
}
