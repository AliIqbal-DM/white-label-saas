<?php

namespace App\Http\Controllers\Tenant;

use App\Actions\Impersonation\EndImpersonation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Support\Impersonation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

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

    public function destroy(Request $request, EndImpersonation $end): RedirectResponse
    {
        // Log out during an impersonation is Stop: the same event, the same
        // cleared session, and the same central tenant page.
        if (Impersonation::active()) {
            return $end();
        }

        // Tenancy is initialized before the session starts, so this session
        // is the tenant database. The central guard is left signed in.
        Auth::guard('tenant')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect()->route('tenant.login');
    }
}
