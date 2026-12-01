<?php

namespace App\Http\Middleware;

use App\Enums\TenantRole;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards a whole tenant area (/admin or /app). The signed-in user during
 * an impersonation is the impersonated user, so an admin impersonating a
 * user is inside /app and is refused here on /admin. That is intentional.
 * Policies still guard each record after this check.
 */
class EnsureTenantRole
{
    public function handle(Request $request, Closure $next, string $role): Response
    {
        $user = $request->user('tenant');
        $expected = TenantRole::tryFrom($role);

        if (! $user instanceof User || $expected === null || $user->role !== $expected) {
            abort(403);
        }

        return $next($request);
    }
}
