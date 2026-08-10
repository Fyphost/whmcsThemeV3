<?php

declare(strict_types=1);

namespace DedicatedCart\Controllers;

use DedicatedCart\Cart\CartManager;
use DedicatedCart\Core\Controller;
use DedicatedCart\Core\Request;
use DedicatedCart\Core\Response;
use DedicatedCart\Core\Session;
use DedicatedCart\Core\View;
use DedicatedCart\Domain\DomainSearchService;
use DedicatedCart\Security\Csrf;
use DedicatedCart\WHMCS\Auth;
use DedicatedCart\WHMCS\DomainPricingService;
use Throwable;

/**
 * Domain availability search (AJAX), proxied to the Fyphost whois API and
 * priced from the WHMCS domain pricing tables.
 *
 * Availability comes from the whois upstream; the PRICE always comes from our
 * own WHMCS configuration, never from the upstream response, so the cart can
 * never quote a price we do not actually sell at. A suggestion whose extension
 * has no configured price is returned with offered = false.
 */
final class DomainController extends Controller
{
    public function __construct(
        View $view,
        Session $session,
        Auth $auth,
        Csrf $csrf,
        private DomainSearchService $domains,
        private DomainPricingService $pricing,
        private CartManager $cart
    ) {
        parent::__construct($view, $session, $auth, $csrf);
    }

    public function search(Request $request): Response
    {
        $term = $request->string('term');
        if ($term === '') {
            $term = $request->string('domain');
        }
        if ($term === '') {
            return $this->json(['success' => false, 'message' => 'Enter a domain to search.'], 422);
        }

        // Country drives the ccTLD suggestion (client profile first, then param).
        $country = (string) (($this->auth->client()['country'] ?? '') ?: $request->string('country'));

        try {
            $results = $this->domains->suggest($term, $country);
        } catch (Throwable $e) {
            return $this->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        $currencyId = $this->cart->currencyId();
        $inCart = $this->cart->domainNames();

        foreach ($results as &$result) {
            $domain = (string) ($result['domain'] ?? '');
            $terms = $this->pricing->registrationTerms($domain, $currencyId);
            $first = $terms[0] ?? null;

            // Our price replaces whatever the whois upstream reported.
            $result['offered']         = $terms !== [];
            $result['terms']           = $terms;
            $result['price']           = $first['amount'] ?? null;
            $result['formatted_price'] = $first['formatted'] ?? '';
            $result['period_label']    = $first['label'] ?? '';
            $result['currency']        = (string) ($this->pricing->forDomain($domain, $currencyId)['currency']['code'] ?? '');
            $result['in_cart']         = in_array(strtolower($domain), $inCart, true);
            // Only an available, priced, non-premium domain can be ordered.
            $result['can_order']       = !empty($result['available'])
                && $terms !== []
                && empty($result['premium']);
        }
        unset($result);

        return $this->json(['success' => true, 'term' => $term, 'results' => $results]);
    }
}
