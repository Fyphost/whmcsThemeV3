<?php

declare(strict_types=1);

namespace DedicatedCart\Core;

use Closure;

/**
 * Regex-backed router supporting named parameters ({id}), HTTP verbs and a
 * simple middleware pipeline. Controller actions are referenced as
 * "Class@method" strings and resolved through the container.
 */
final class Router
{
    /** @var array<int,array{method:string,pattern:string,regex:string,vars:array<int,string>,handler:mixed,middleware:array<int,string>}> */
    private array $routes = [];

    /** @var array<int,string> */
    private array $groupMiddleware = [];
    private string $groupPrefix = '';

    public function __construct(private Container $container)
    {
    }

    public function get(string $path, mixed $handler, array $middleware = []): void
    {
        $this->add('GET', $path, $handler, $middleware);
    }

    public function post(string $path, mixed $handler, array $middleware = []): void
    {
        $this->add('POST', $path, $handler, $middleware);
    }

    /**
     * Group routes under a shared prefix and middleware set.
     */
    public function group(string $prefix, array $middleware, Closure $callback): void
    {
        $previousPrefix = $this->groupPrefix;
        $previousMiddleware = $this->groupMiddleware;

        $this->groupPrefix = $previousPrefix . $prefix;
        $this->groupMiddleware = array_merge($previousMiddleware, $middleware);

        $callback($this);

        $this->groupPrefix = $previousPrefix;
        $this->groupMiddleware = $previousMiddleware;
    }

    private function add(string $method, string $path, mixed $handler, array $middleware): void
    {
        $pattern = $this->groupPrefix . $path;
        $pattern = '/' . trim($pattern, '/');
        if ($pattern === '/') {
            $pattern = '/';
        }

        $vars = [];
        $regex = preg_replace_callback('#\{([a-zA-Z_][a-zA-Z0-9_]*)\}#', function ($m) use (&$vars) {
            $vars[] = $m[1];
            return '([^/]+)';
        }, $pattern);

        $this->routes[] = [
            'method'     => $method,
            'pattern'    => $pattern,
            'regex'      => '#^' . $regex . '$#',
            'vars'       => $vars,
            'handler'    => $handler,
            'middleware' => array_merge($this->groupMiddleware, $middleware),
        ];
    }

    /**
     * Match the request and dispatch through middleware to the handler.
     */
    public function dispatch(Request $request): Response
    {
        $method = $request->method();
        $path = $request->path();

        foreach ($this->routes as $route) {
            if ($route['method'] !== $method) {
                continue;
            }
            if (!preg_match($route['regex'], $path, $matches)) {
                continue;
            }

            array_shift($matches);
            $params = [];
            foreach ($route['vars'] as $i => $name) {
                $params[$name] = $matches[$i] ?? null;
            }

            return $this->runPipeline($route, $request, $params);
        }

        return $this->notFound($request);
    }

    /**
     * @param array{handler:mixed,middleware:array<int,string>} $route
     * @param array<string,mixed> $params
     */
    private function runPipeline(array $route, Request $request, array $params): Response
    {
        $middlewareStack = $route['middleware'];

        $core = function (Request $request) use ($route, $params): Response {
            return $this->invokeHandler($route['handler'], $request, $params);
        };

        $pipeline = array_reduce(
            array_reverse($middlewareStack),
            function (Closure $next, string $middlewareId): Closure {
                return function (Request $request) use ($next, $middlewareId): Response {
                    /** @var Middleware $middleware */
                    $middleware = $this->container->make($middlewareId);
                    return $middleware->handle($request, $next);
                };
            },
            $core
        );

        return $pipeline($request);
    }

    /**
     * @param array<string,mixed> $params
     */
    private function invokeHandler(mixed $handler, Request $request, array $params): Response
    {
        if ($handler instanceof Closure) {
            $result = $handler($request, $params);
            return $this->normalise($result);
        }

        if (is_string($handler) && str_contains($handler, '@')) {
            [$class, $method] = explode('@', $handler, 2);
            $instance = $this->container->make($class);
            $result = $instance->{$method}($request, $params);
            return $this->normalise($result);
        }

        return $this->notFound($request);
    }

    private function normalise(mixed $result): Response
    {
        if ($result instanceof Response) {
            return $result;
        }
        if (is_array($result)) {
            return Response::json($result);
        }
        return Response::make((string) $result);
    }

    private function notFound(Request $request): Response
    {
        if ($request->isAjax()) {
            return Response::json(['error' => 'Not found'], 404);
        }
        $view = $this->container->make(View::class);
        if ($view instanceof View && $view->exists('errors.404')) {
            return Response::make($view->render('errors.404', ['title' => 'Page not found']), 404);
        }
        return Response::notFound('<h1>404 - Page not found</h1>');
    }
}
