<?php

declare(strict_types=1);

namespace DedicatedCart\Http\Middleware;

use Closure;
use DedicatedCart\Core\Middleware;
use DedicatedCart\Core\Request;
use DedicatedCart\Core\Response;
use DedicatedCart\Core\Session;
use DedicatedCart\WHMCS\Auth;

use function DedicatedCart\Support\url;

/**
 * Ensures a WHMCS client is authenticated before accessing protected routes.
 */
final class RequireAuth implements Middleware
{
    public function __construct(private Auth $auth, private Session $session)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->auth->check()) {
            return $next($request);
        }

        if ($request->isAjax()) {
            return Response::json(['error' => 'unauthenticated', 'redirect' => url('login')], 401);
        }

        $this->session->set('_intended_url', $request->path());
        $this->session->flash('error', 'Please sign in to continue.');
        return Response::redirect(url('login'));
    }
}
