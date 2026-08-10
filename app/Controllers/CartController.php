<?php

declare(strict_types=1);

namespace DedicatedCart\Controllers;

use DedicatedCart\Cart\CartManager;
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
        private PricingService $pricing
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
        // VPS/hosting configuration inline.
        foreach ($summary['items'] as &$item) {
            $groups = $this->configOptions->forProduct((int) $item['product_id'], $currencyId);
            $selected = [];
            foreach (($item['config_options'] ?? []) as $sel) {
                $selected[(int) $sel['configid']] = ['optionid' => (int) $sel['optionid'], 'qty' => (int) ($sel['qty'] ?? 1)];
            }
            $item['config_groups']   = $groups;
            $item['config_selected'] = $selected;
        }
        unset($item);

        return $this->render('cart.index', [
            'title'        => 'Your Cart',
            'summary'      => $summary,
            'promo'        => $this->cart->promoCode(),
            'user_country' => strtoupper((string) (($this->auth->client()['country'] ?? '') ?: 'IN')),
        ]);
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
