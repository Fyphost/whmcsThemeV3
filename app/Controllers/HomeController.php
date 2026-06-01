<?php

declare(strict_types=1);

namespace DedicatedCart\Controllers;

use DedicatedCart\Core\Controller;
use DedicatedCart\Core\Request;
use DedicatedCart\Core\Response;
use DedicatedCart\Core\Session;
use DedicatedCart\Core\View;
use DedicatedCart\Security\Csrf;
use DedicatedCart\WHMCS\Auth;
use DedicatedCart\WHMCS\ProductService;

/**
 * Landing page - hero + featured dedicated server plans.
 */
final class HomeController extends Controller
{
    public function __construct(
        View $view,
        Session $session,
        Auth $auth,
        Csrf $csrf,
        private ProductService $products
    ) {
        parent::__construct($view, $session, $auth, $csrf);
    }

    public function index(Request $request): Response
    {
        $featured = array_slice($this->products->list(['sort' => 'price_asc']), 0, 3);

        return $this->render('home.index', [
            'title'    => 'Premium Dedicated Servers',
            'featured' => $featured,
        ]);
    }
}
