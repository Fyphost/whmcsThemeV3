<?php

declare(strict_types=1);

namespace DedicatedCart\Core;

use Closure;

/**
 * Middleware contract. Implementations may short-circuit by returning a
 * Response, or call $next($request) to continue the pipeline.
 */
interface Middleware
{
    public function handle(Request $request, Closure $next): Response;
}
