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
use DedicatedCart\Models\Cart as CartModel;
use DedicatedCart\Models\CartRecovery;
use DedicatedCart\Security\Csrf;
use DedicatedCart\WHMCS\Auth;
use DedicatedCart\WHMCS\ConfigOptionService;
use DedicatedCart\WHMCS\PricingService;
use DedicatedCart\WHMCS\ProductService;
use Throwable;

use function DedicatedCart\Support\config;

/**
 * Cart page + AJAX cart operations.
 */
final class CartController extends Controller
{
    public function __construct(
        View $view,
        Session $session,
        Auth $auth,
        Csrf $csrf,
        private CartManager $cart,
        private ConfigOptionService $configOptions,
        private ProductService $products,
        private PricingService $pricing,
        private DomainCartService $domainCart
    ) {
        parent::__construct($view, $session, $auth, $csrf);
    }

    private function withContext(Request $request): void
    {
        $this->cart->setRequestContext($request->ip(), $request->userAgent());
    }

    public function index(Request $request): Response
    {
        $this->withContext($request);

        // Multi-domain entry: /cart?domain=a.com&domain=b.in&domain=c.online
        // Each name is verified (valid, offered, available) before it is added.
        $domains = $request->queryList('domain');
        if ($domains !== [] && $request->int('pid') <= 0) {
            return $this->configureDomainsFromUrl($request, $domains);
        }

        // URL-driven configuration: /cart?pid=4&currency=USD&billingcycle=triennially&domain=...
        // Configures a fresh single-plan cart, then redirects to the clean /cart
        // URL so a refresh never re-adds the product.
        if ($request->int('pid') > 0) {
            return $this->configureFromUrl($request);
        }

        $summary = $this->cart->summary();
        $currencyId = (int) ($summary['currency']['id'] ?? 0);

        // Attach the product's configurable-option groups (OS, location, etc.)
        // plus the currently-selected choice per option, so the cart can offer
        // VPS/hosting configuration inline. Standalone domain lines have no
        // product configurable options.
        foreach ($summary['items'] as &$item) {
            if (!empty($item['is_domain'])) {
                $item['config_groups']   = [];
                $item['config_selected'] = [];
                continue;
            }
            $groups = $this->configOptions->forProduct((int) $item['product_id'], $currencyId);
            $selected = [];
            foreach (($item['config_options'] ?? []) as $sel) {
                $selected[(int) $sel['configid']] = ['optionid' => (int) $sel['optionid'], 'qty' => (int) ($sel['qty'] ?? 1)];
            }
            $item['config_groups']   = $groups;
            $item['config_selected'] = $selected;
        }
        unset($item);

        $client = $this->auth->client();

        return $this->render('cart.index', [
            'title'        => 'Your Cart',
            'summary'      => $summary,
            'promo'        => $this->cart->promoCode(),
            'user_country' => strtoupper((string) (($client['country'] ?? '') ?: 'IN')),
            // Outcome of the most recent domain link, so the cart can explain any
            // name that could not be added.
            'domain_results' => $this->session->getFlash('domain_results'),
            'billing_contact' => $this->billingContactPreview($client),
            // Order-level domain settings (nameservers + registrant), shared by
            // every domain because that is how WHMCS stores them.
            'domain_settings' => $this->cart->domainSettings(),
        ]);
    }

    /**
     * A short, human summary of the billing address used as the default
     * registrant contact for domain registrations.
     *
     * @param array<string,mixed>|null $client
     */
    private function billingContactPreview(?array $client): string
    {
        if ($client === null) {
            return '';
        }

        $name = trim(((string) ($client['firstname'] ?? '')) . ' ' . ((string) ($client['lastname'] ?? '')));
        $location = array_filter([
            (string) ($client['address1'] ?? ''),
            (string) ($client['city'] ?? ''),
            (string) ($client['state'] ?? ''),
            (string) ($client['postcode'] ?? ''),
            (string) ($client['country'] ?? ''),
        ], static fn ($part) => trim($part) !== '');

        return trim($name . ($location !== [] ? ', ' . implode(', ', $location) : ''));
    }

    /**
     * Build the domain portion of the cart from a multi-domain link.
     *
     * Domains are MERGED into the cart: names already present keep the settings
     * the customer chose, and domains added by other means are never removed.
     * The redirect to a clean /cart is what makes a refresh idempotent.
     *
     * @param array<int,string> $domains
     */
    private function configureDomainsFromUrl(Request $request, array $domains): Response
    {
        // Apply currency first so domains are priced in the requested currency.
        $currencyCode = $request->string('currency');
        if ($currencyCode !== '') {
            $currencyId = $this->pricing->currencyIdForCode($currencyCode);
            if ($currencyId > 0) {
                $this->cart->setCurrency($currencyId);
            }
        }

        $result = $this->domainCart->addMany($domains, $this->domainDefaultsFromRequest($request));

        // Anything added at all is a success (per-domain problems are listed on
        // the cart page); nothing added means the whole link failed.
        $message = $this->domainCart->summarise($result);
        if ($message !== '') {
            $result['added'] !== [] ? $this->withSuccess($message) : $this->withError($message);
        }

        $this->session->flash('domain_results', $result);

        ActivityLog::record('domain_url_entry', [
            'requested' => $domains,
            'added'     => array_column($result['added'], 'domain'),
            'rejected'  => array_column($result['rejected'], 'domain'),
        ], $this->auth->id(), session_id(), $request->ip());

        return $this->redirect('cart');
    }

    /**
     * Optional registration defaults carried on a domain link, e.g.
     *   /cart?domain=a.com&period=2&privacy=0&ns1=ns1.host.com&ns2=ns2.host.com
     */
    private function domainDefaultsFromRequest(Request $request): DomainConfig
    {
        $years = $request->int('period');
        if ($years <= 0) {
            $years = $request->int('years', 1);
        }

        $nameservers = [];
        for ($i = 1; $i <= DomainConfig::MAX_NAMESERVERS; $i++) {
            $host = $request->string('ns' . $i);
            if ($host !== '') {
                $nameservers[] = $host;
            }
        }

        // Privacy defaults to on (it is free); ?privacy=0 opts out.
        $privacy = true;
        if ($request->has('privacy')) {
            $privacy = !in_array(strtolower($request->string('privacy', '1')), ['0', 'false', 'no', 'off'], true);
        }

        return new DomainConfig(
            registrationPeriod: DomainConfig::clampPeriod($years),
            idProtection: $privacy,
            nameserverMode: $nameservers !== [] ? DomainConfig::NS_CUSTOM : DomainConfig::NS_DEFAULT,
            nameservers: $nameservers
        );
    }

    /**
     * Build a fresh single-plan cart from URL parameters, then redirect to the
     * clean cart URL.
     */
    private function configureFromUrl(Request $request): Response
    {
        $productId = $request->int('pid');
        $this->cart->clear();

        $currencyCode = $request->string('currency');
        if ($currencyCode !== '') {
            $currencyId = $this->pricing->currencyIdForCode($currencyCode);
            if ($currencyId > 0) {
                $this->cart->setCurrency($currencyId);
            }
        }

        if ($this->products->find($productId, $this->cart->currencyId()) === null) {
            $this->withError('That product is not available.');
            $catalog = (string) config('catalog.url', '');
            return $catalog !== '' ? Response::redirect($catalog) : $this->redirect('cart');
        }

        $cycle = $this->pricing->normaliseCycle($request->string('billingcycle'));
        $this->cart->add($productId, $cycle, [], $request->string('domain'));

        $promo = $request->string('promocode');
        if ($promo !== '') {
            $this->cart->applyPromo($promo);
        }

        ActivityLog::record('cart_url_config', ['product_id' => $productId, 'cycle' => $cycle ?: 'default'], $this->auth->id(), session_id(), $request->ip());

        return $this->redirect('cart');
    }

    /**
     * AJAX: lightweight summary for the header / mini-cart.
     */
    public function summary(Request $request): Response
    {
        $this->withContext($request);
        $summary = $this->cart->summary();

        return $this->json([
            'item_count' => $summary['item_count'],
            'total'      => $summary['total'],
            'formatted'  => $summary['formatted'],
            'items'      => array_map(static fn ($i) => [
                'line_id'  => $i['line_id'],
                'name'     => $i['name'],
                'cycle'    => $i['billing_cycle_label'],
                'first'    => $i['formatted_first'],
            ], $summary['items']),
        ]);
    }

    public function add(Request $request): Response
    {
        $this->withContext($request);

        $productId = $request->int('product_id');
        if ($productId <= 0) {
            return $this->json(['success' => false, 'message' => 'Please choose a server.'], 422);
        }
        $cycle = $request->string('billing_cycle', 'monthly');
        $domain = $request->string('domain');
        $selections = $this->normaliseConfig($request->array('config'));

        $lineId = $this->cart->add($productId, $cycle, $selections, $domain, 1, $request->float('domain_price'));
        $summary = $this->cart->summary();

        ActivityLog::record('add_to_cart', [
            'product_id' => $productId,
            'line_id'    => $lineId,
        ], $this->auth->id(), session_id(), $request->ip());

        return $this->json([
            'success'    => true,
            'message'    => 'Added to cart',
            'line_id'    => $lineId,
            'item_count' => $summary['item_count'],
            'total'      => $summary['formatted']['total'],
        ]);
    }

    public function update(Request $request): Response
    {
        $this->withContext($request);

        $lineId = $request->string('line_id');
        $cycle = $request->string('billing_cycle', 'monthly');
        $domain = $request->string('domain');
        $selections = $this->normaliseConfig($request->array('config'));

        $ok = $this->cart->updateItem($lineId, $cycle, $selections, $domain, $request->float('domain_price'));
        $summary = $this->cart->summary();

        return $this->json([
            'success'    => $ok,
            'item_count' => $summary['item_count'],
            'total'      => $summary['formatted']['total'],
        ], $ok ? 200 : 404);
    }

    public function remove(Request $request): Response
    {
        $this->withContext($request);
        $ok = $this->cart->remove($request->string('line_id'));
        $summary = $this->cart->summary();

        return $this->json([
            'success'    => $ok,
            'item_count' => $summary['item_count'],
            'total'      => $summary['formatted']['total'],
        ]);
    }

    public function clear(Request $request): Response
    {
        $this->withContext($request);
        $this->cart->clear();
        return $this->json(['success' => true, 'item_count' => 0]);
    }

    public function applyPromo(Request $request): Response
    {
        $this->withContext($request);
        $code = $request->string('promo_code');
        $this->cart->applyPromo($code);

        $summary = $this->cart->summary();
        if ($summary['promo'] === null) {
            $this->cart->removePromo();
            return $this->json([
                'success' => false,
                'message' => $summary['promo_message'] ?? 'Invalid promo code.',
            ], 422);
        }

        ActivityLog::record('promo_applied', ['code' => $code], $this->auth->id(), session_id(), $request->ip());

        return $this->json([
            'success'  => true,
            'message'  => 'Promo code applied',
            'discount' => $summary['formatted']['discount'],
            'total'    => $summary['formatted']['total'],
        ]);
    }

    public function removePromo(Request $request): Response
    {
        $this->withContext($request);
        $this->cart->removePromo();
        return $this->json(['success' => true]);
    }

    /**
     * Abandoned-cart recovery link entry point.
     */
    public function recover(Request $request, array $params): Response
    {
        $token = (string) ($params['token'] ?? '');
        try {
            $recovery = CartRecovery::where('recovery_token', $token)->first();
            if ($recovery) {
                $cart = CartModel::find($recovery->cart_id);
                if ($cart && $cart->status !== CartModel::STATUS_CONVERTED) {
                    $this->cart->restoreState($cart->data());
                    $recovery->recovered_at = date('Y-m-d H:i:s');
                    $recovery->save();
                    $cart->status = CartModel::STATUS_RECOVERED;
                    $cart->save();

                    ActivityLog::record('cart_recovered', ['cart_id' => $cart->id], $cart->client_id, session_id(), $request->ip());
                    $this->withSuccess('Welcome back! We restored your cart.');
                    return $this->redirect('cart');
                }
            }
        } catch (Throwable $e) {
            // fall through
        }

        $this->withError('This recovery link is no longer valid.');
        return $this->redirect('servers');
    }

    /**
     * @param array<string,mixed> $config
     * @return array<int,array{configid:int,optionid:int,qty:int}>
     */
    private function normaliseConfig(array $config): array
    {
        $selections = [];
        foreach ($config as $configId => $choice) {
            if (!is_array($choice)) {
                continue;
            }
            $selections[] = [
                'configid' => (int) $configId,
                'optionid' => (int) ($choice['optionid'] ?? 0),
                'qty'      => max(1, (int) ($choice['qty'] ?? 1)),
            ];
        }
        return $selections;
    }
}
