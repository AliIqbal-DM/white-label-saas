<?php

namespace App\Http\Controllers\Central;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class AuthenticatedSessionController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('Central/Login');
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate('central');

        $request->session()->regenerate();

        return redirect()->intended(route('central.dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        // The central session is stored in the platform database.
        // Logging out this guard does not end a tenant session.
        Auth::guard('central')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect()->route('central.login');
    }
}
