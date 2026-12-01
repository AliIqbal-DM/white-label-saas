<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class EnsureTenantIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $tenant = tenant();

        if (! $tenant instanceof Tenant) {
            return $next($request);
        }

        // The domain resolver skips a tenant that is already initialized in
        // this process, and a resolver cache would keep the old status.
        // Re-read the row so a suspension applies on this request.
        $tenant->refresh();

        // The database may not exist yet. This page is rendered from the
        // central row, before the session starts, and it does not query
        // the tenant database.
        if ($tenant->isProvisioning() || $tenant->isFailed()) {
            return Inertia::render('Tenant/Unavailable')
                ->toResponse($request)
                ->setStatusCode(503);
        }

        if ($tenant->isSuspended()) {
            // Shared branding is already registered. The closure runs in
            // toResponse(), after tenancy is initialized and before the session.
            return Inertia::render('Tenant/Suspended')
                ->toResponse($request)
                ->setStatusCode(403);
        }

        return $next($request);
    }
}
