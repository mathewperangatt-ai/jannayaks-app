<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * P2-11 (Phase 2 QA): a signed-out visitor pressing Back must not see the
 * private page the browser cached from the previous session. Any response
 * generated FOR an authenticated session is marked no-store so browsers and
 * intermediaries never retain it. Public pages stay cacheable.
 */
class NoStoreWhenAuthenticated
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        if ($request->user() !== null) {
            $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
        }

        return $response;
    }
}
