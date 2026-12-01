<?php

namespace App\Http\Controllers\Tenant;

use App\Actions\Impersonation\EndImpersonation;
use App\Enums\ImpersonationEndReason;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use App\Support\Impersonation;
use App\Support\TenantArea;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class AuthenticatedSessionController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('Tenant/Login');
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate('tenant');

        $request->session()->regenerate();

        $user = $request->user('tenant');

        abort_unless($user instanceof User, 403);

        // A guest who asked for the other area is not sent there after login.
        $intended = $request->session()->get('url.intended');

        if (is_string($intended) && TenantArea::belongsToOtherArea($intended, $user)) {
            $request->session()->forget('url.intended');
        }

        return redirect()->intended(TenantArea::homeFor($user));
    }

    public function destroy(Request $request, EndImpersonation $end): HttpResponse
    {
        // Log out during an impersonation ends it with its own audit reason.
        // A central one returns a 409 location to the central domain. A
        // tenant one is a normal redirect to this tenant's login.
        if (Impersonation::active()) {
            return $end(ImpersonationEndReason::LoggedOut);
        }

        // Tenancy is initialized before the session starts, so this session
        // is the tenant database. The central guard is left signed in.
        Auth::guard('tenant')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect()->route('tenant.login');
    }
}
