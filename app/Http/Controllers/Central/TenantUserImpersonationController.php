<?php

namespace App\Http\Controllers\Central;

use App\Actions\Impersonation\StartCentralImpersonation;
use App\Exceptions\ImpersonationException;
use App\Http\Controllers\Controller;
use App\Models\CentralAdmin;
use App\Models\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class TenantUserImpersonationController extends Controller
{
    /**
     * Inertia::location sends the browser to the tenant host. A normal
     * Inertia visit would try to stay on the central domain.
     */
    public function store(Request $request, Tenant $tenant, string $user, StartCentralImpersonation $start): Response|RedirectResponse
    {
        $admin = $request->user('central');

        if (! $admin instanceof CentralAdmin) {
            abort(403);
        }

        try {
            $url = $start($admin, $tenant, $user);
        } catch (ImpersonationException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return Inertia::location($url);
    }
}
