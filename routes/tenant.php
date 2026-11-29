<?php

declare(strict_types=1);

use App\Http\Controllers\Tenant\AccountController;
use App\Http\Controllers\Tenant\AuthenticatedSessionController;
use App\Http\Controllers\Tenant\BrandingAssetController;
use App\Http\Controllers\Tenant\DashboardController;
use App\Http\Controllers\Tenant\UserController;
use App\Http\Middleware\EnsureTenantIsActive;
use App\Http\Middleware\UseTenantGuard;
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
    // Before the session is saved, including on login. See UseTenantGuard.
    UseTenantGuard::class,
])->name('tenant.')->group(function () {
    Route::get('/', fn () => redirect()->route('tenant.dashboard'));

    Route::middleware('guest:tenant')->group(function () {
        Route::get('login', [AuthenticatedSessionController::class, 'create'])->name('login');
        Route::post('login', [AuthenticatedSessionController::class, 'store']);
    });

    // auth:tenant selects the tenant guard again once someone is signed in,
    // which is what Gate reads for the policies on these routes.
    Route::middleware('auth:tenant')->group(function () {
        Route::get('dashboard', DashboardController::class)->name('dashboard');
        Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

        // {user} is bound from this tenant's database. Tenancy is already
        // initialized, so the same numeric id in another tenant is a different row,
        // and an id that exists only there is a 404 here.
        Route::get('users', [UserController::class, 'index'])->name('users.index');
        Route::get('users/create', [UserController::class, 'create'])->name('users.create');
        Route::post('users', [UserController::class, 'store'])->name('users.store');
        Route::get('users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
        Route::put('users/{user}', [UserController::class, 'update'])->name('users.update');
        Route::put('users/{user}/password', [UserController::class, 'password'])->name('users.password');
        Route::delete('users/{user}', [UserController::class, 'destroy'])->name('users.destroy');

        // Any signed-in tenant user, and only their own row. A role field
        // is rejected by the form requests.
        Route::get('account', [AccountController::class, 'edit'])->name('account.edit');
        Route::put('account/profile', [AccountController::class, 'updateProfile'])->name('account.profile.update');
        Route::put('account/password', [AccountController::class, 'updatePassword'])->name('account.password.update');
    });
});
