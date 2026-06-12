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

use function DedicatedCart\Support\config;

/**
 * No on-site catalogue: the homepage redirects to the main marketing site.
 * Products are added to the cart exclusively via /order.php?pid=...
 */
final class HomeController extends Controller
{
    public function __construct(
        View $view,
        Session $session,
        Auth $auth,
        Csrf $csrf
    ) {
        parent::__construct($view, $session, $auth, $csrf);
    }

    public function index(Request $request): Response
    {
        $url = (string) config('catalog.url', '');
        return $url !== '' ? Response::redirect($url) : $this->redirect('cart');
    }
}
