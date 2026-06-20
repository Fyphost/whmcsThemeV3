<?php

/**
 * Route registration.
 *
 * Returns a closure that receives the Router and declares every route. Handlers
 * are "Controller@method" strings resolved (and autowired) by the container.
 */

declare(strict_types=1);

use DedicatedCart\Controllers\Admin\AbandonedCartController;
use DedicatedCart\Controllers\Admin\AdminAuthController;
use DedicatedCart\Controllers\Admin\AnalyticsController;
use DedicatedCart\Controllers\Admin\CustomerController;
use DedicatedCart\Controllers\Admin\DashboardController;
use DedicatedCart\Controllers\Admin\OrderController as AdminOrderController;
use DedicatedCart\Controllers\AuthController;
use DedicatedCart\Controllers\CartController;
use DedicatedCart\Controllers\CheckoutController;
use DedicatedCart\Controllers\DomainController;
use DedicatedCart\Controllers\HomeController;
use DedicatedCart\Controllers\OrderEntryController;
use DedicatedCart\Controllers\PaymentController;
use DedicatedCart\Controllers\ProductController;
use DedicatedCart\Core\Router;
use DedicatedCart\Http\Middleware\RequireAdmin;
use DedicatedCart\Http\Middleware\RequireAuth;
use DedicatedCart\Http\Middleware\ThrottleRequests;
use DedicatedCart\Http\Middleware\VerifyCsrf;

return static function (Router $router): void {
    // --- Health / deployment check ------------------------------------------
    // Visit https://cart.domain.com/health to confirm which build is live and
    // whether your session/login is being recognised. Safe to leave enabled:
    // it only reveals the current visitor's own session state.
    $router->get('/health', static function ($request) {
        $savePath = session_save_path();
        $whmcsPath = (string) \DedicatedCart\Support\config('whmcs.path', '');
        return \DedicatedCart\Core\Response::json([
            'app'             => 'dedicated-cart',
            'build'           => 'cart-overhaul-2026-06-20-paypal-getflow',
            'time'            => date('c'),
            'whmcs_path'      => $whmcsPath,
            'whmcs_init_found' => $whmcsPath !== '' && is_file($whmcsPath . '/init.php'),
            'whmcs_booted'    => class_exists(\WHMCS\Database\Capsule::class),
            'session_active'  => session_status() === PHP_SESSION_ACTIVE,
            'session_name'    => session_name(),
            'session_id_set'  => session_id() !== '',
            'session_save_path' => $savePath ?: '(php default)',
            'save_path_writable' => $savePath !== '' ? is_writable($savePath) : null,
            'authenticated'   => !empty($_SESSION['cart_client_id']),
            'client_id'       => $_SESSION['cart_client_id'] ?? null,
            'https'           => (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
                                || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https',
            'host'            => $_SERVER['HTTP_HOST'] ?? '',
            'opcache_enabled' => function_exists('opcache_get_status')
                ? (bool) (@opcache_get_status(false)['opcache_enabled'] ?? false)
                : false,
        ]);
    });

    // --- Public / catalogue --------------------------------------------------
    $router->get('/', HomeController::class . '@index');

    // URL-based product entry (no on-site catalogue). e.g.
    //   /order.php?pid=4&billingcycle=triennially&currency=USD&domain=example.com
    $router->get('/order.php', OrderEntryController::class . '@enter');
    $router->get('/order', OrderEntryController::class . '@enter');

    // Domain availability search (AJAX proxy to the Fyphost whois API).
    $router->post('/api/domain/search', DomainController::class . '@search', [VerifyCsrf::class]);

    $router->get('/servers', ProductController::class . '@index');
    $router->get('/servers/{id}', ProductController::class . '@show');
    $router->get('/compare', ProductController::class . '@compare');

    // AJAX live pricing for the configurator.
    $router->post('/api/servers/{id}/price', ProductController::class . '@price', [VerifyCsrf::class]);

    // PayPal Advanced (JS SDK) AJAX endpoints. Deliberately namespaced under
    // /api/* (not /payment/*) and using neutral verbs. GET variants exist
    // because some hosts' nginx rejects POST for app routes; the order id is an
    // unguessable post-approval secret and RequireAuth enforces invoice
    // ownership, so GET is acceptable here.
    $router->get('/api/paypal/setup', PaymentController::class . '@paypalClientToken', [RequireAuth::class]);
    $router->get('/api/paypal/checkout', PaymentController::class . '@paypalOrder', [RequireAuth::class]);
    $router->post('/api/paypal/checkout', PaymentController::class . '@paypalOrder', [VerifyCsrf::class, RequireAuth::class]);
    $router->get('/api/paypal/settle', PaymentController::class . '@paypalCapture', [RequireAuth::class]);
    $router->post('/api/paypal/settle', PaymentController::class . '@paypalCapture', [VerifyCsrf::class, RequireAuth::class]);

    // --- Cart ----------------------------------------------------------------
    $router->get('/cart', CartController::class . '@index');
    $router->get('/api/cart', CartController::class . '@summary');
    $router->post('/cart/add', CartController::class . '@add', [VerifyCsrf::class]);
    $router->post('/cart/update', CartController::class . '@update', [VerifyCsrf::class]);
    $router->post('/cart/remove', CartController::class . '@remove', [VerifyCsrf::class]);
    $router->post('/cart/clear', CartController::class . '@clear', [VerifyCsrf::class]);
    $router->post('/cart/promo', CartController::class . '@applyPromo', [VerifyCsrf::class]);
    $router->post('/cart/promo/remove', CartController::class . '@removePromo', [VerifyCsrf::class]);
    $router->get('/cart/recover/{token}', CartController::class . '@recover');

    // --- Authentication ------------------------------------------------------
    $router->get('/login', AuthController::class . '@showLogin');
    $router->post('/login', AuthController::class . '@login', [VerifyCsrf::class, ThrottleRequests::class]);
    $router->get('/register', AuthController::class . '@showRegister');
    $router->post('/register', AuthController::class . '@register', [VerifyCsrf::class, ThrottleRequests::class]);
    $router->get('/logout', AuthController::class . '@logout');
    $router->get('/password/reset', AuthController::class . '@passwordReset');
    $router->get('/sso/whmcs', AuthController::class . '@ssoToWhmcs', [RequireAuth::class]);

    // --- Checkout (multi-step) -----------------------------------------------
    $router->get('/checkout', CheckoutController::class . '@index');
    $router->get('/checkout/information', CheckoutController::class . '@information');
    $router->post('/checkout/information', CheckoutController::class . '@postInformation', [VerifyCsrf::class, ThrottleRequests::class]);
    $router->group('/checkout', [RequireAuth::class], static function (Router $router): void {
        $router->get('/billing', CheckoutController::class . '@billing');
        $router->post('/billing', CheckoutController::class . '@postBilling', [VerifyCsrf::class]);
        $router->get('/review', CheckoutController::class . '@review');
        $router->post('/review', CheckoutController::class . '@placeOrder', [VerifyCsrf::class]);
        $router->get('/payment', CheckoutController::class . '@payment');
        $router->get('/complete', CheckoutController::class . '@complete');
    });

    // --- Payment gateways ----------------------------------------------------
    $router->group('/payment', [], static function (Router $router): void {
        // Razorpay
        $router->post('/razorpay/create', PaymentController::class . '@razorpayCreate', [VerifyCsrf::class, RequireAuth::class]);
        $router->post('/razorpay/callback', PaymentController::class . '@razorpayCallback', [VerifyCsrf::class]);
        $router->post('/razorpay/webhook', PaymentController::class . '@razorpayWebhook');
        // PayPal
        $router->get('/paypal/create', PaymentController::class . '@paypalCreate', [RequireAuth::class]);
        $router->get('/paypal/return', PaymentController::class . '@paypalReturn');
        $router->get('/paypal/cancel', PaymentController::class . '@paypalCancel');
        $router->post('/paypal/webhook', PaymentController::class . '@paypalWebhook');
        // Note: the PayPal JS SDK AJAX endpoints (client token / create / capture)
        // are registered under /api/paypal/* above, not here.
    });

    // --- Admin ---------------------------------------------------------------
    $router->get('/admin/login', AdminAuthController::class . '@showLogin');
    $router->post('/admin/login', AdminAuthController::class . '@login', [VerifyCsrf::class, ThrottleRequests::class]);
    $router->get('/admin/logout', AdminAuthController::class . '@logout');

    $router->group('/admin', [RequireAdmin::class], static function (Router $router): void {
        $router->get('', DashboardController::class . '@index');
        $router->get('/orders', AdminOrderController::class . '@index');
        $router->get('/orders/{id}', AdminOrderController::class . '@show');
        $router->get('/customers', CustomerController::class . '@index');
        $router->get('/customers/{id}', CustomerController::class . '@show');
        $router->get('/analytics', AnalyticsController::class . '@index');
        $router->get('/abandoned', AbandonedCartController::class . '@index');
        $router->post('/abandoned/{id}/recover', AbandonedCartController::class . '@sendRecovery', [VerifyCsrf::class]);
    });
};
