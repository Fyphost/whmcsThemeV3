<?php

declare(strict_types=1);

namespace DedicatedCart\Http\Middleware;

use Closure;
use DedicatedCart\Core\Middleware;
use DedicatedCart\Core\Request;
use DedicatedCart\Core\Response;
use DedicatedCart\Core\Session;

use function DedicatedCart\Support\url;

/**
 * Restricts /admin routes to authenticated WHMCS admins (validated against
 * tbladmins during admin login and stored in the session).
 */
final class RequireAdmin implements Middleware
{
    public function __construct(private Session $session)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->session->get('admin_id') && $this->session->get('admin_username')) {
            return $next($request);
        }

        if ($request->isAjax()) {
            return Response::json(['error' => 'forbidden'], 403);
        }

        $this->session->set('_admin_intended', $request->path());
        return Response::redirect(url('admin/login'));
    }
}
