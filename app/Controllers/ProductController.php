<?php

declare(strict_types=1);

namespace DedicatedCart\Controllers;

use DedicatedCart\Cart\CartItem;
use DedicatedCart\Cart\PriceCalculator;
use DedicatedCart\Core\Controller;
use DedicatedCart\Core\Request;
use DedicatedCart\Core\Response;
use DedicatedCart\Core\Session;
use DedicatedCart\Core\View;
use DedicatedCart\Models\ActivityLog;
use DedicatedCart\Security\Csrf;
use DedicatedCart\WHMCS\Auth;
use DedicatedCart\WHMCS\ConfigOptionService;
use DedicatedCart\WHMCS\ProductService;

/**
 * Product catalogue + configurator. Reads everything live from WHMCS.
 */
final class ProductController extends Controller
{
    public function __construct(
        View $view,
        Session $session,
        Auth $auth,
        Csrf $csrf,
        private ProductService $products,
        private ConfigOptionService $configOptions,
        private PriceCalculator $calculator
    ) {
        parent::__construct($view, $session, $auth, $csrf);
    }

    /**
     * Listing page with search / filter / sort.
     */
    public function index(Request $request): Response
    {
        $filters = [
            'group'    => $request->int('group'),
            'search'   => $request->string('q'),
            'location' => $request->string('location'),
            'sort'     => $request->string('sort', 'recommended'),
        ];

        $products = $this->products->list($filters);

        ActivityLog::record('catalogue_view', ['filters' => $filters], $this->auth->id(), session_id(), $request->ip());

        return $this->render('products.index', [
            'title'      => 'Dedicated Servers',
            'products'   => $products,
            'groups'     => $this->products->groups(),
            'locations'  => $this->products->locations(),
            'filters'    => $filters,
        ]);
    }

    /**
     * Single product configurator.
     */
    public function show(Request $request, array $params): Response
    {
        $productId = (int) ($params['id'] ?? 0);
        $product = $this->products->find($productId);

        if ($product === null) {
            return $this->render('errors.404', ['title' => 'Server not found'], 404);
        }

        $configGroups = $this->configOptions->forProduct($productId);

        ActivityLog::record('product_view', ['product_id' => $productId], $this->auth->id(), session_id(), $request->ip());

        return $this->render('products.show', [
            'title'        => $product['name'],
            'product'      => $product,
            'configGroups' => $configGroups,
        ]);
    }

    /**
     * Plan comparison view.
     */
    public function compare(Request $request): Response
    {
        $ids = array_filter(array_map('intval', explode(',', $request->string('ids'))));
        $products = $ids
            ? array_values(array_filter(array_map(fn ($id) => $this->products->find($id), $ids)))
            : $this->products->list(['sort' => 'price_asc']);

        return $this->render('products.compare', [
            'title'    => 'Compare Dedicated Servers',
            'products' => array_slice($products, 0, 4),
        ]);
    }

    /**
     * AJAX endpoint: live price for the current configuration.
     */
    public function price(Request $request, array $params): Response
    {
        $productId = (int) ($params['id'] ?? 0);
        $cycle = $request->string('billing_cycle', 'monthly');
        $domain = $request->string('domain');
        $selections = $this->normaliseConfig($request->array('config'));

        $item = new CartItem(CartItem::newLineId(), $productId, $cycle, $selections, $domain);
        $priced = $this->calculator->priceItem($item, 0);

        if ($priced === null) {
            return $this->json(['success' => false, 'message' => 'Invalid product or configuration.'], 422);
        }

        return $this->json(['success' => true, 'pricing' => $priced]);
    }

    /**
     * Convert the front-end config map { configId: {optionid, qty} } into the
     * internal selection list.
     *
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
