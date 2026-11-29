<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * The default guard is central. Gate and the database session handler both
 * read that guard, not the tenant guard named on a route.
 *
 * auth:tenant does call shouldUse once someone is signed in, but login is
 * only guest:tenant. The session row is written at the end of the request,
 * so without this the sessions.user_id column stays empty and a later
 * password change cannot delete that login.
 */
class UseTenantGuard
{
    public function handle(Request $request, Closure $next): Response
    {
        Auth::shouldUse('tenant');

        // auth.driver is a singleton. A previous request in this process
        // (a test, or a long-running worker) may already have resolved the
        // central guard. Forget it so the session handler resolves the
        // tenant guard selected above.
        app()->forgetInstance(Guard::class);
        app()->forgetInstance('auth.driver');

        return $next($request);
    }
}
