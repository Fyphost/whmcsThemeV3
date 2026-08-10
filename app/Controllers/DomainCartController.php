<?php

declare(strict_types=1);

namespace DedicatedCart\Controllers;

use DedicatedCart\Cart\CartManager;
use DedicatedCart\Cart\DomainCartService;
use DedicatedCart\Cart\DomainConfig;
use DedicatedCart\Core\Controller;
use DedicatedCart\Core\Request;
use DedicatedCart\Core\Response;
use DedicatedCart\Core\Session;
use DedicatedCart\Core\View;
use DedicatedCart\Models\ActivityLog;
use DedicatedCart\Security\Csrf;
use DedicatedCart\Security\Validator;
use DedicatedCart\WHMCS\Auth;

/**
 * Domain-registration cart operations (AJAX).
 *
 * Adding a domain always goes through DomainCartService, which verifies the name
 * is valid, on an extension we sell, and actually available before it can enter
 * the cart.
 *
 * Settings are split by what WHMCS can actually store:
 *   - per domain (tbldomains columns): registration term, WHOIS privacy
 *   - per order (tblorders columns):   nameservers, registrant contact
 */
final class DomainCartController extends Controller
{
    public function __construct(
        View $view,
        Session $session,
        Auth $auth,
        Csrf $csrf,
        private CartManager $cart,
        private DomainCartService $domainCart
    ) {
        parent::__construct($view, $session, $auth, $csrf);
    }

    private function withContext(Request $request): void
    {
        $this->cart->setRequestContext($request->ip(), $request->userAgent());
    }

    /**
     * Verify and add one or more domains to the cart.
     */
    public function add(Request $request): Response
    {
        $this->withContext($request);

        // Accept a single "domain" or a list of "domains".
        $domains = $request->queryList('domains');
        if ($domains === []) {
            $single = $request->string('domain');
            if ($single !== '') {
                $domains = [$single];
            }
        }

        if ($domains === []) {
            return $this->json(['success' => false, 'message' => 'Enter a domain name.'], 422);
        }

        if (count($domains) === 1) {
            $result = $this->domainCart->addOne($domains[0]);

            ActivityLog::record('domain_added', [
                'domain' => $result['domain'],
                'ok'     => $result['ok'],
                'reason' => $result['reason'],
            ], $this->auth->id(), session_id(), $request->ip());

            $summary = $this->cart->summary();

            return $this->json([
                'success'    => $result['ok'],
                'message'    => $result['message'],
                'domain'     => $result['domain'],
                'reason'     => $result['reason'],
                'line_id'    => $result['line_id'],
                'item_count' => $summary['item_count'],
                'total'      => $summary['formatted']['total'],
            ], $result['ok'] ? 200 : 422);
        }

        $batch = $this->domainCart->addMany($domains);
        $summary = $this->cart->summary();

        ActivityLog::record('domain_added_bulk', [
            'added'    => array_column($batch['added'], 'domain'),
            'rejected' => array_column($batch['rejected'], 'domain'),
        ], $this->auth->id(), session_id(), $request->ip());

        // Names already in the cart count as success - nothing was wrong with
        // the request, there was simply nothing to do.
        $ok = $batch['added'] !== [] || $batch['existing'] !== [];

        return $this->json([
            'success'    => $ok,
            'message'    => $this->domainCart->summarise($batch),
            'added'      => $batch['added'],
            'existing'   => $batch['existing'],
            'rejected'   => $batch['rejected'],
            'skipped'    => $batch['skipped'],
            'over_limit' => $batch['over_limit'],
            'item_count' => $summary['item_count'],
            'total'      => $summary['formatted']['total'],
        ], $ok ? 200 : 422);
    }

    /**
     * Update one domain's registration term and WHOIS privacy choice.
     */
    public function update(Request $request): Response
    {
        $this->withContext($request);

        $lineId = $request->string('line_id');
        $item = $this->cart->getItem($lineId);
        if ($item === null || !$item->isDomain()) {
            return $this->json(['success' => false, 'message' => 'That domain is not in your cart.'], 404);
        }

        $current = $item->domainConfig();

        $years = $request->int('period', $current->registrationPeriod);
        $privacy = $request->has('privacy')
            ? $this->boolean($request->input('privacy'))
            : $current->idProtection;

        // Nameservers and the registrant are order-level and are managed by
        // updateSettings(); they are carried over untouched here.
        $this->cart->updateDomain($lineId, new DomainConfig(
            registrationPeriod: DomainConfig::clampPeriod($years),
            idProtection: $privacy,
            dnsManagement: $current->dnsManagement,
            emailForwarding: $current->emailForwarding,
            nameserverMode: $current->nameserverMode,
            nameservers: $current->nameservers,
            useBillingContact: $current->useBillingContact,
            contact: $current->contact
        ));

        $summary = $this->cart->summary();

        return $this->json([
            'success'    => true,
            'message'    => 'Domain updated.',
            'item_count' => $summary['item_count'],
            'total'      => $summary['formatted']['total'],
        ]);
    }

    /**
     * Update the order-level domain settings: nameservers and the registrant
     * address. Applied to every domain in the cart, because WHMCS stores both on
     * the order rather than per domain.
     */
    public function updateSettings(Request $request): Response
    {
        $this->withContext($request);

        if ($this->cart->domainItems() === []) {
            return $this->json(['success' => false, 'message' => 'There are no domains in your cart.'], 404);
        }

        $current = $this->cart->domainSettings();

        // --- Nameservers -----------------------------------------------------
        $mode = strtolower($request->string('nameserver_mode', $current->nameserverMode)) === DomainConfig::NS_CUSTOM
            ? DomainConfig::NS_CUSTOM
            : DomainConfig::NS_DEFAULT;

        $nameservers = [];
        if ($mode === DomainConfig::NS_CUSTOM) {
            $nameservers = $request->queryList('nameservers');
            if ($nameservers === []) {
                for ($i = 1; $i <= DomainConfig::MAX_NAMESERVERS; $i++) {
                    $host = $request->string('ns' . $i);
                    if ($host !== '') {
                        $nameservers[] = $host;
                    }
                }
            }

            $clean = DomainConfig::sanitiseNameservers($nameservers);
            if (count($clean) < 2) {
                return $this->json([
                    'success' => false,
                    'message' => 'Please enter at least two valid nameservers (for example ns1.example.com).',
                ], 422);
            }
            $nameservers = $clean;
        }

        // --- Registrant address ----------------------------------------------
        $useBilling = $request->has('use_billing_contact')
            ? $this->boolean($request->input('use_billing_contact'))
            : $current->useBillingContact;

        $contact = [];
        if (!$useBilling) {
            $contact = DomainConfig::sanitiseContact($request->array('contact'));
            $error = $this->validateContact($contact);
            if ($error !== null) {
                return $this->json(['success' => false, 'message' => $error], 422);
            }
        }

        $applied = $this->cart->applyDomainSettingsToAll($mode, $nameservers, $useBilling, $contact);

        ActivityLog::record('domain_settings_updated', [
            'nameserver_mode'     => $mode,
            'use_billing_contact' => $useBilling,
            'domains'             => $applied,
        ], $this->auth->id(), session_id(), $request->ip());

        return $this->json([
            'success' => true,
            'message' => $applied === 1
                ? 'Domain settings saved.'
                : 'Domain settings saved for all ' . $applied . ' domains.',
            'applied' => $applied,
        ]);
    }

    /**
     * Validate a custom registrant contact, mirroring registry requirements.
     *
     * @param array<string,string> $contact
     */
    private function validateContact(array $contact): ?string
    {
        $validator = Validator::make($contact, [
            'firstname'   => 'required|max:60',
            'lastname'    => 'required|max:60',
            'email'       => 'required|email',
            'address1'    => 'required|max:150',
            'city'        => 'required|max:80',
            'state'       => 'required|max:80',
            'postcode'    => 'required|max:20',
            // sanitiseContact() drops anything that is not a real ISO country
            // code, so an invalid value arrives here as missing.
            'country'     => 'required|min:2|max:2',
            'phonenumber' => 'required|phone',
        ]);

        if ($validator->fails()) {
            return $validator->firstError() ?? 'Please complete the registrant address.';
        }
        return null;
    }

    /**
     * @param mixed $value
     */
    private function boolean($value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_scalar($value)) {
            return !in_array(strtolower(trim((string) $value)), ['', '0', 'false', 'no', 'off'], true);
        }
        return false;
    }
}
