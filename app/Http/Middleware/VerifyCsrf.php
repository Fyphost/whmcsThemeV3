<?php

declare(strict_types=1);

namespace DedicatedCart\Http\Middleware;

use Closure;
use DedicatedCart\Core\Middleware;
use DedicatedCart\Core\Request;
use DedicatedCart\Core\Response;
use DedicatedCart\Security\Csrf;

/**
 * Rejects state-changing requests (POST) that do not carry a valid CSRF token.
 * Token may arrive via the "_token" field or the "X-CSRF-Token" header.
 */
final class VerifyCsrf implements Middleware
{
    public function __construct(private Csrf $csrf)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (!$request->isPost()) {
            return $next($request);
        }

        $token = $request->string('_token') ?: $request->header('X-CSRF-Token', '');

        if (!$this->csrf->validate($token)) {
            if ($request->isAjax()) {
                return Response::json(['error' => 'csrf', 'message' => 'Invalid or expired token.'], 419);
            }
            return Response::make('<h1>419 - Page expired</h1><p>Please refresh and try again.</p>', 419);
        }

        return $next($request);
    }
}
