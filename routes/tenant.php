<?php

declare(strict_types=1);

use App\Http\Controllers\Tenant\AuthenticatedSessionController;
use App\Http\Controllers\Tenant\BrandingAssetController;
use App\Http\Controllers\Tenant\DashboardController;
use App\Http\Middleware\EnsureTenantIsActive;
use Illuminate\Support\Facades\Route;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;

/*
| Tenant routes. Tenancy is initialized before the session starts
| (see bootstrap/app.php), so database sessions stay in the tenant database.
*/

// Public files. Inside tenancy initialization, but before EnsureTenantIsActive
// and auth, so a guest and a suspended tenant can still load the logo.
// No session: a public cache must not store a Set-Cookie response.
Route::middleware([
    InitializeTenancyByDomain::class,
    PreventAccessFromCentralDomains::class,
])->group(function () {
    Route::get('branding/logo', [BrandingAssetController::class, 'logo'])->name('tenant.branding.logo');
    Route::get('branding/favicon', [BrandingAssetController::class, 'favicon'])->name('tenant.branding.favicon');
});

Route::middleware([
    'web',
    InitializeTenancyByDomain::class,
    PreventAccessFromCentralDomains::class,
    // After the tenant is known, and before guest or auth middleware,
    // so a suspended account cannot open login or stay signed in.
    EnsureTenantIsActive::class,
])->name('tenant.')->group(function () {
    Route::get('/', fn () => redirect()->route('tenant.dashboard'));

    Route::middleware('guest:tenant')->group(function () {
        Route::get('login', [AuthenticatedSessionController::class, 'create'])->name('login');
        Route::post('login', [AuthenticatedSessionController::class, 'store']);
    });

    // auth:tenant calls Auth::shouldUse('tenant') for the rest of this
    // request. Gate reads that default guard, so a policy sees the tenant
    // user here and a central admin on central routes.
    Route::middleware('auth:tenant')->group(function () {
        Route::get('dashboard', DashboardController::class)->name('dashboard');
        Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
    });
});
