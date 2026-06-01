<?php

declare(strict_types=1);

namespace DedicatedCart\Http\Middleware;

use Closure;
use DedicatedCart\Core\Middleware;
use DedicatedCart\Core\Request;
use DedicatedCart\Core\Response;
use DedicatedCart\Security\RateLimiter;

/**
 * Generic per-IP throttle for sensitive endpoints. Only POST requests are
 * counted so browsing the forms is never blocked.
 */
final class ThrottleRequests implements Middleware
{
    public function __construct(private RateLimiter $limiter)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (!$request->isPost()) {
            return $next($request);
        }

        $bucket = 'route_' . trim($request->path(), '/');
        if (!$this->limiter->attempt($bucket, $request->ip())) {
            if ($request->isAjax()) {
                return Response::json([
                    'error'   => 'rate_limited',
                    'message' => 'Too many requests. Please slow down.',
                ], 429);
            }
            return Response::make('<h1>429 - Too Many Requests</h1><p>Please wait a moment and try again.</p>', 429);
        }

        return $next($request);
    }
}
