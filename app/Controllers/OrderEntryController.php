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
use DedicatedCart\Security\Csrf;
use DedicatedCart\WHMCS\Auth;
use DedicatedCart\WHMCS\PricingService;
use DedicatedCart\WHMCS\ProductService;

use function DedicatedCart\Support\config;

/**
 * URL-based product entry. There is no on-site catalogue: orders begin from a
 * link such as:
 *
 *   /order.php?pid=4&billingcycle=triennially&currency=USD&promocode=WELCOME&domain=example.com
 *
 * The product is added to the cart and the visitor is taken to the cart to
 * configure and check out. Unknown products send the visitor to the main site.
 */
final class OrderEntryController extends Controller
{
    public function __construct(
        View $view,
        Session $session,
        Auth $auth,
        Csrf $csrf,
        private CartManager $cart,
        private ProductService $products,
        private PricingService $pricing
    ) {
        parent::__construct($view, $session, $auth, $csrf);
    }

    public function enter(Request $request): Response
    {
        $this->cart->setRequestContext($request->ip(), $request->userAgent());

        $productId = $request->int('pid');
        if ($productId <= 0) {
            // A domain-only link (/order?domain=a.com&domain=b.com) is handled by
            // the cart, which verifies and adds each name. Forward the query
            // string untouched so every repeated ?domain= value survives.
            if ($request->queryList('domain') !== []) {
                $query = (string) ($_SERVER['QUERY_STRING'] ?? '');
                return $this->redirect('cart' . ($query !== '' ? '?' . $query : ''));
            }
            return $this->redirectAway();
        }

        // Each order link starts a fresh single-plan cart (Hostinger-style),
        // so refreshing or re-opening the link never stacks duplicate items.
        $this->cart->clear();

        // Apply currency first so the priced cart uses the requested currency.
        $currencyCode = $request->string('currency');
        if ($currencyCode !== '') {
            $currencyId = $this->pricing->currencyIdForCode($currencyCode);
            if ($currencyId > 0) {
                $this->cart->setCurrency($currencyId);
            }
        }

        $product = $this->products->find($productId, $this->cart->currencyId());
        if ($product === null) {
            $this->withError('That product is not available.');
            return $this->redirectAway();
        }

        $cycle = $this->pricing->normaliseCycle($request->string('billingcycle'));
        $domain = $request->string('domain');

        $lineId = $this->cart->add($productId, $cycle, [], $domain);

        $promo = $request->string('promocode');
        if ($promo !== '') {
            $this->cart->applyPromo($promo);
        }

        ActivityLog::record('order_entry', [
            'product_id' => $productId,
            'line_id'    => $lineId,
            'cycle'      => $cycle ?: 'default',
        ], $this->auth->id(), session_id(), $request->ip());

        return $this->redirect('cart');
    }

    private function redirectAway(): Response
    {
        $url = (string) config('catalog.url', '');
        return $url !== '' ? Response::redirect($url) : $this->redirect('cart');
    }
}
