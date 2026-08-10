<?php

declare(strict_types=1);

namespace DedicatedCart\Controllers;

use DedicatedCart\Cart\CartManager;
use DedicatedCart\Core\Controller;
use DedicatedCart\Core\Request;
use DedicatedCart\Core\Response;
use DedicatedCart\Core\Session;
use DedicatedCart\Core\View;
use DedicatedCart\Domain\DomainVerifier;
use DedicatedCart\Models\ActivityLog;
use DedicatedCart\Security\Csrf;
use DedicatedCart\Security\Validator;
use DedicatedCart\WHMCS\Auth;
use DedicatedCart\WHMCS\ClientService;
use DedicatedCart\WHMCS\OrderService;
use Throwable;

use function DedicatedCart\Support\config;

/**
 * Multi-step checkout:
 *   1. Customer information (register / sign in for guests)
 *   2. Billing address
 *   3. Review order
 *   4. Payment (gateway selection + redirect/handoff)
 * On "place order" the WHMCS records are created and the cart is converted.
 */
final class CheckoutController extends Controller
{
    public function __construct(
        View $view,
        Session $session,
        Auth $auth,
        Csrf $csrf,
        private CartManager $cart,
        private ClientService $clients,
        private OrderService $orders,
        private DomainVerifier $verifier
    ) {
        parent::__construct($view, $session, $auth, $csrf);
    }

    /**
     * Re-verify every standalone domain line and remove any that is no longer
     * registerable.
     *
     * A lookup that cannot be completed is treated as still-ordered rather than
     * removed, so an upstream outage never silently empties a paid-for cart; the
     * registrar remains the final authority in that case.
     *
     * @return array<int,string> Domains removed from the cart.
     */
    private function recheckDomains(): array
    {
        $removed = [];

        foreach ($this->cart->domainItems() as $item) {
            $verdict = $this->verifier->verify($item->domain, $this->cart->currencyId());

            if ($verdict['ok'] || $verdict['reason'] === DomainVerifier::REASON_UNVERIFIED) {
                continue;
            }

            $this->cart->remove($item->lineId);
            $removed[] = $item->domain;
        }

        return $removed;
    }

    private function ctx(Request $request): void
    {
        $this->cart->setRequestContext($request->ip(), $request->userAgent());
    }

    public function index(Request $request): Response
    {
        return $this->redirect('checkout/information');
    }

    /**
     * Step 1 - customer information.
     */
    public function information(Request $request): Response
    {
        $this->ctx($request);
        if ($this->cart->isEmpty()) {
            $this->withError('Your cart is empty.');
            return $this->redirect('servers');
        }

        ActivityLog::record('checkout_step', ['step' => 'information'], $this->auth->id(), session_id(), $request->ip());

        return $this->render('checkout.information', [
            'title'   => 'Checkout · Your details',
            'step'    => 1,
            'client'  => $this->auth->client(),
            'summary' => $this->cart->summary(),
        ]);
    }

    public function postInformation(Request $request): Response
    {
        $this->ctx($request);

        // Logged-in customers just update their contact details and continue.
        if ($this->auth->check()) {
            $this->clients->update((int) $this->auth->id(), [
                'firstname'   => $request->string('firstname'),
                'lastname'    => $request->string('lastname'),
                'companyname' => $request->string('companyname'),
                'phonenumber' => $request->string('phonenumber'),
            ]);
            return $this->redirect('checkout/billing');
        }

        // Guests: create a WHMCS account on the fly, then sign in.
        $validator = Validator::make($request->all(), [
            'firstname'   => 'required|max:60',
            'lastname'    => 'required|max:60',
            'email'       => 'required|email',
            'phonenumber' => 'required|phone',
            'password'    => 'required|min:8',
        ]);
        if ($validator->fails()) {
            $this->session->flashInput($request->all());
            $this->withError($validator->firstError() ?? 'Please check your details.');
            return $this->redirect('checkout/information');
        }

        try {
            $clientId = $this->clients->register([
                'firstname'   => $request->string('firstname'),
                'lastname'    => $request->string('lastname'),
                'email'       => $request->string('email'),
                'password'    => (string) $request->input('password'),
                'companyname' => $request->string('companyname'),
                'phonenumber' => $request->string('phonenumber'),
                'country'     => $request->string('country', 'IN'),
                'ip'          => $request->ip(),
            ]);
        } catch (Throwable $e) {
            $this->session->flashInput($request->all());
            $this->withError($e->getMessage());
            return $this->redirect('checkout/information');
        }

        $this->auth->loginById($clientId);
        return $this->redirect('checkout/billing');
    }

    /**
     * Step 2 - billing address.
     */
    public function billing(Request $request): Response
    {
        $this->ctx($request);
        if ($this->cart->isEmpty()) {
            return $this->redirect('servers');
        }

        ActivityLog::record('checkout_step', ['step' => 'billing'], $this->auth->id(), session_id(), $request->ip());

        return $this->render('checkout.billing', [
            'title'   => 'Checkout · Billing address',
            'step'    => 2,
            'client'  => $this->auth->client(),
            'summary' => $this->cart->summary(),
        ]);
    }

    public function postBilling(Request $request): Response
    {
        $this->ctx($request);

        $validator = Validator::make($request->all(), [
            'address1' => 'required|max:150',
            'city'     => 'required|max:80',
            'state'    => 'required|max:80',
            'postcode' => 'required|max:20',
            'country'  => 'required|max:2',
        ]);
        if ($validator->fails()) {
            $this->session->flashInput($request->all());
            $this->withError($validator->firstError() ?? 'Please complete your billing address.');
            return $this->redirect('checkout/billing');
        }

        $this->clients->update((int) $this->auth->id(), [
            'address1' => $request->string('address1'),
            'address2' => $request->string('address2'),
            'city'     => $request->string('city'),
            'state'    => $request->string('state'),
            'postcode' => $request->string('postcode'),
            'country'  => $request->string('country'),
        ]);

        return $this->redirect('checkout/review');
    }

    /**
     * Step 3 - review.
     */
    public function review(Request $request): Response
    {
        $this->ctx($request);
        if ($this->cart->isEmpty()) {
            return $this->redirect('servers');
        }

        ActivityLog::record('checkout_step', ['step' => 'review'], $this->auth->id(), session_id(), $request->ip());

        return $this->render('checkout.review', [
            'title'   => 'Checkout · Review',
            'step'    => 3,
            'client'  => $this->auth->client(),
            'summary' => $this->cart->summary(),
        ]);
    }

    /**
     * Create the WHMCS order + invoice, then move on to payment.
     */
    public function placeOrder(Request $request): Response
    {
        $this->ctx($request);
        if ($this->cart->isEmpty()) {
            return $this->redirect('servers');
        }

        $client = $this->auth->client();
        if ($client === null) {
            return $this->redirect('login');
        }

        // Require a billing address before creating the order.
        if (empty($client['address1']) || empty($client['country'])) {
            $this->withError('Please complete your billing address first.');
            return $this->redirect('checkout/billing');
        }

        // Domains are verified when they enter the cart, but a cart can sit for
        // days (or be restored from an abandoned-cart email), so availability is
        // re-checked immediately before anything is invoiced. Charging for a name
        // that has since been taken would mean a failed registration and a refund.
        $unavailable = $this->recheckDomains();
        if ($unavailable !== []) {
            ActivityLog::record('domain_recheck_failed', ['domains' => $unavailable], (int) $client['id'], session_id(), $request->ip());
            $this->withError(
                'These domains are no longer available and have been removed from your cart: '
                . implode(', ', $unavailable) . '. Please review your order.'
            );
            return $this->redirect($this->cart->isEmpty() ? 'cart' : 'checkout/review');
        }

        $summary = $this->cart->summary($client);

        // Default the gateway to match the order currency (INR -> Razorpay,
        // other/USD -> PayPal) so the WHMCS "Invoice Created" email shows the
        // correct payment method instead of always Razorpay.
        $currencyCode   = strtoupper((string) ($summary['currency']['code'] ?? ''));
        $defaultGateway = $currencyCode === 'INR' ? 'razorpay' : 'paypalcheckout';
        $gateway        = $request->string('gateway', $defaultGateway);

        try {
            $result = $this->orders->createOrder(
                (int) $client['id'],
                $summary,
                $gateway,
                ['ip' => $request->ip(), 'notes' => 'Placed via Dedicated Cart']
            );
        } catch (Throwable $e) {
            ActivityLog::record('order_failed', ['error' => $e->getMessage()], (int) $client['id'], session_id(), $request->ip());
            $this->withError('We could not place your order: ' . $e->getMessage());
            return $this->redirect('checkout/review');
        }

        // Persist the pending order/invoice for the payment step.
        $domains = [];
        foreach (($summary['items'] ?? []) as $it) {
            if (!empty($it['domain'])) {
                $domains[] = [
                    'domain'     => (string) $it['domain'],
                    'free'       => !empty($it['domain_is_free']),
                    'price'      => (string) ($it['formatted_domain'] ?? ''),
                    // Standalone registrations carry their own term and privacy.
                    'registered' => !empty($it['is_domain']),
                    'period'     => (string) ($it['billing_cycle_label'] ?? '1 Year'),
                    'privacy'    => !empty($it['id_protection']['requested']),
                ];
            }
        }

        $this->session->set('pending_order', [
            'order_id'          => $result['order_id'],
            'invoice_id'        => $result['invoice_id'],
            'order_num'         => $result['order_num'],
            'total'             => $result['total'],
            'currency'          => $summary['currency'],
            'gateway'           => $gateway,
            'savings'           => $summary['savings_total'] ?? 0,
            'formatted_savings' => $summary['formatted']['savings'] ?? '',
            'domains'           => $domains,
            'service_id'        => (int) ($result['service_id'] ?? 0),
        ]);

        $this->cart->markConverted($result['order_id']);

        ActivityLog::record('order_created', [
            'order_id'   => $result['order_id'],
            'invoice_id' => $result['invoice_id'],
            'total'      => $result['total'],
        ], (int) $client['id'], session_id(), $request->ip());

        return $this->redirect('checkout/payment');
    }

    /**
     * Step 4 - payment.
     */
    public function payment(Request $request): Response
    {
        $pending = $this->session->get('pending_order');
        if (!is_array($pending)) {
            $this->withError('No pending order found.');
            return $this->redirect('cart');
        }

        ActivityLog::record('checkout_step', ['step' => 'payment'], $this->auth->id(), session_id(), $request->ip());

        // Route gateways by currency:
        //   INR        -> Razorpay only (Razorpay settles in INR)
        //   USD/others -> PayPal only (PayPal does not support INR)
        // Prevents sending a USD amount to the INR gateway (and vice versa).
        $code          = strtoupper((string) ($pending['currency']['code'] ?? ''));
        $razorpayReady = (bool) config('payments.razorpay.key_id');
        $paypalReady   = (bool) config('payments.paypal.client_id');

        return $this->render('checkout.payment', [
            'title'   => 'Checkout · Payment',
            'step'    => 4,
            'pending' => $pending,
            'client'  => $this->auth->client(),
            'gateways' => [
                'razorpay' => $razorpayReady && $code === 'INR',
                'paypal'   => $paypalReady && $this->isPaypalCurrencySupported($pending),
            ],
        ]);
    }

    /**
     * Order confirmation / thank-you page.
     */
    public function complete(Request $request): Response
    {
        $completed = $this->session->get('completed_order') ?: $this->session->get('pending_order');
        if (!is_array($completed)) {
            return $this->redirect('servers');
        }
        $this->session->forget('completed_order');

        return $this->render('checkout.complete', [
            'title'    => 'Order complete',
            'order'    => $completed,
            'paid'     => (bool) ($completed['paid'] ?? false),
        ]);
    }

    /**
     * PayPal does not support all currencies (notably INR is unsupported).
     * Only show the PayPal button when the order currency is in the supported set.
     */
    private function isPaypalCurrencySupported(array $pending): bool
    {
        $code = strtoupper((string) ($pending['currency']['code'] ?? ''));
        $supported = [
            'USD', 'EUR', 'GBP', 'AUD', 'CAD', 'JPY', 'CHF', 'HKD', 'SGD',
            'SEK', 'DKK', 'NOK', 'NZD', 'PLN', 'BRL', 'MXN', 'PHP', 'TWD',
            'THB', 'CZK', 'HUF', 'ILS', 'MYR', 'RUB',
        ];
        return in_array($code, $supported, true);
    }
}
