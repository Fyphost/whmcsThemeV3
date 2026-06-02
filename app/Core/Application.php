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
            \DedicatedCart\Payments\GatewayConfig::class,
            \DedicatedCart\Payments\RazorpayGateway::class,
            \DedicatedCart\Payments\PayPalGateway::class,
            \DedicatedCart\Cart\PriceCalculator::class,
            \DedicatedCart\Cart\CartManager::class,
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
            // Boot WHMCS FIRST. init.php starts the WHMCS client-area session and
            // wires up Capsule. We then SHARE that session instead of starting a
            // second, competing one - otherwise login state written after boot
            // lands in WHMCS's session but is read back from ours, so the user
            // appears logged out on the next request.
            $this->container->make(WhmcsBootstrap::class)->boot();

            // Adopt WHMCS's active session if one exists, otherwise start ours.
            $this->session->start();

            // WHMCS -> cart SSO: adopt an existing WHMCS client login if present.
            $this->container->make(Auth::class)->adoptWhmcsSessionIfPresent();

            $response = $this->router->dispatch($request);
        } catch (Throwable $e) {
            // If WHMCS failed to boot we still need a session for error display.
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
