<?php

namespace App\Http\Middleware;

use App\Models\Domain;
use App\Models\Tenant;
use App\Support\Branding\TenantBrandingResolver;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs before InitializeTenancyByDomain. A provisioning or failed tenant
 * may not have a database, and starting tenancy would point the default
 * connection at it while code still believes it is inside the tenant.
 */
class RejectInactiveTenant
{
    public function handle(Request $request, Closure $next): Response
    {
        $domain = Domain::query()
            ->where('domain', $request->getHost())
            ->first();

        $tenant = $domain?->tenant;

        if (! $tenant instanceof Tenant || (! $tenant->isProvisioning() && ! $tenant->isFailed())) {
            return $next($request);
        }

        // The logo and favicon controllers read tenant(). Serving them
        // would have to start tenancy, so a tenant that is not active
        // gets a 404 instead of a file.
        if ($this->wantsBrandingAsset($request)) {
            abort(404);
        }

        return Inertia::render('Tenant/Unavailable', [
            'branding' => app(TenantBrandingResolver::class)->forTenant($tenant),
        ])->toResponse($request)->setStatusCode(503);
    }

    private function wantsBrandingAsset(Request $request): bool
    {
        return in_array($request->route()?->getName(), [
            'tenant.branding.logo',
            'tenant.branding.favicon',
        ], true);
    }
}
