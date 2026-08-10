<?php

declare(strict_types=1);

namespace DedicatedCart\Core;

use DedicatedCart\Security\Csrf;
use DedicatedCart\Security\RateLimiter;
use DedicatedCart\WHMCS\Auth;
use DedicatedCart\WHMCS\Bootstrap as WhmcsBootstrap;
use Throwable;

use function DedicatedCart\Support\config;
use function DedicatedCart\Support\logger;

/**
 * Application kernel. Wires the container, registers core services, boots
 * WHMCS, loads routes and dispatches the incoming request.
 */
final class Application
{
    private Container $container;
    private Router $router;
    private Session $session;

    public function __construct(private string $basePath)
    {
        $this->container = new Container();
        $this->registerCoreServices();
        $this->router = new Router($this->container);
        $this->container->instance(Router::class, $this->router);
        $this->loadRoutes();
    }

    public function container(): Container
    {
        return $this->container;
    }

    private function registerCoreServices(): void
    {
        $c = $this->container;
        $c->instance(self::class, $this);

        $c->singleton(Session::class, fn () => new Session());
        $c->singleton(View::class, fn () => new View($this->basePath . '/views'));
        $c->singleton(Csrf::class, fn (Container $c) => new Csrf($c->make(Session::class)));
        $c->singleton(RateLimiter::class, fn () => new RateLimiter(
            $this->basePath . '/storage/cache',
            (int) config('security.rate_limit_max', 60),
            (int) config('security.rate_limit_window', 60)
        ));

        // WHMCS integration layer (Bootstrap is a singleton so init.php loads once).
        $c->singleton(WhmcsBootstrap::class, fn () => new WhmcsBootstrap((string) config('whmcs.path')));
        $c->singleton(Auth::class, fn (Container $c) => new Auth(
            $c->make(Session::class),
            $c->make(WhmcsBootstrap::class)
        ));

        // Domain services + cart engine are singletons so per-request caches
        // (currency lookups, cart state) are shared. Constructor dependencies
        // are autowired by the container.
        foreach ([
            \DedicatedCart\WHMCS\PricingService::class,
            \DedicatedCart\WHMCS\ProductService::class,
            \DedicatedCart\WHMCS\ConfigOptionService::class,
            \DedicatedCart\WHMCS\PromotionService::class,
            \DedicatedCart\WHMCS\TaxService::class,
            \DedicatedCart\WHMCS\ClientService::class,
            \DedicatedCart\WHMCS\OrderService::class,
            // Domain pricing is a singleton so the TLD price table is fetched
            // once per request and shared by the cart, the search and the
            // verifier instead of once per consumer.
            \DedicatedCart\WHMCS\DomainPricingService::class,
            \DedicatedCart\Domain\DomainSearchService::class,
            \DedicatedCart\Domain\DomainVerifier::class,
            \DedicatedCart\Payments\GatewayConfig::class,
            \DedicatedCart\Payments\RazorpayGateway::class,
            \DedicatedCart\Payments\PayPalGateway::class,
            \DedicatedCart\Cart\PriceCalculator::class,
            \DedicatedCart\Cart\CartManager::class,
            \DedicatedCart\Cart\DomainCartService::class,
        ] as $service) {
            $c->singleton($service, fn (Container $c) => $c->build($service));
        }

        $this->session = $c->make(Session::class);
    }

    private function loadRoutes(): void
    {
        $register = require $this->basePath . '/config/routes.php';
        $register($this->router);
    }

    public function run(): void
    {
        $request = Request::capture();

        try {
            // Boot WHMCS (init.php + Capsule + hooks). This may start WHMCS's own
            // session; we capture any existing WHMCS login now, then run our OWN
            // isolated session so WHMCS cannot hijack the session our cookie maps
            // to (the previous shared-session approach lost login state because
            // writes landed in WHMCS's session but reads came from ours).
            $this->container->make(WhmcsBootstrap::class)->boot();

            $auth = $this->container->make(Auth::class);
            $whmcsClientId = $auth->detectWhmcsClientId();

            // Start the cart's own session (closes any active WHMCS session first).
            $this->session->start();

            // WHMCS -> cart SSO: if WHMCS recognised a client (shared cookie),
            // adopt it when the cart visitor isn't already signed in.
            if ($whmcsClientId !== null) {
                $auth->adoptIfGuest($whmcsClientId);
            }

            // Per-request session trace (only when APP_DEBUG=true). This is the
            // fastest way to see whether the session cookie is coming back and
            // whether the login value persists across requests.
            if (config('app.debug')) {
                logger('request.trace', [
                    'path'           => $request->path(),
                    'sid'            => session_id(),
                    'sname'          => session_name(),
                    'cookie_present' => isset($_COOKIE[session_name()]),
                    'cart_client_id' => $_SESSION['cart_client_id'] ?? null,
                    'whmcs_detected' => $whmcsClientId,
                ], 'debug');
            }

            $response = $this->router->dispatch($request);
        } catch (Throwable $e) {
            if (session_status() !== PHP_SESSION_ACTIVE) {
                $this->session->start();
            }
            $response = $this->handleException($e, $request);
        }

        $response->send();
    }

    private function handleException(Throwable $e, Request $request): Response
    {
        logger('Unhandled exception: ' . $e->getMessage(), [
            'file'  => $e->getFile() . ':' . $e->getLine(),
            'trace' => config('app.debug') ? $e->getTraceAsString() : '(hidden)',
        ], 'error');

        if (config('app.debug')) {
            $body = '<h1>Application Error</h1><pre>'
                . htmlspecialchars($e->getMessage() . "\n\n" . $e->getTraceAsString(), ENT_QUOTES)
                . '</pre>';
        } else {
            $body = '<h1>Something went wrong</h1><p>Please try again later.</p>';
        }

        if ($request->isAjax()) {
            return Response::json([
                'error'   => 'server_error',
                'message' => config('app.debug') ? $e->getMessage() : 'Server error',
            ], 500);
        }

        return Response::make($body, 500);
    }
}
