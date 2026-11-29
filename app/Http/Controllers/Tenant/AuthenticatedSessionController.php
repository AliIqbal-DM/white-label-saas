<?php

namespace App\Http\Controllers\Tenant;

use App\Actions\Impersonation\EndImpersonation;
use App\Enums\ImpersonationEndReason;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Support\Impersonation;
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

        return redirect()->intended(route('tenant.dashboard'));
    }

    public function destroy(Request $request, EndImpersonation $end): HttpResponse
    {
        // Log out during an impersonation is the same exit as Stop, with
        // its own audit reason. The return is a Response because an Inertia
        // visit gets a 409 location, not a RedirectResponse.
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
