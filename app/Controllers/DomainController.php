<?php

declare(strict_types=1);

namespace DedicatedCart\Controllers;

use DedicatedCart\Core\Controller;
use DedicatedCart\Core\Request;
use DedicatedCart\Core\Response;
use DedicatedCart\Core\Session;
use DedicatedCart\Core\View;
use DedicatedCart\Domain\DomainSearchService;
use DedicatedCart\Security\Csrf;
use DedicatedCart\WHMCS\Auth;
use Throwable;

/**
 * Domain availability search (AJAX), proxied to the Fyphost whois API.
 */
final class DomainController extends Controller
{
    public function __construct(
        View $view,
        Session $session,
        Auth $auth,
        Csrf $csrf,
        private DomainSearchService $domains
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

        return $this->json(['success' => true, 'term' => $term, 'results' => $results]);
    }
}
