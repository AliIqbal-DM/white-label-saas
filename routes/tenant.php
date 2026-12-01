<?php

declare(strict_types=1);

use App\Http\Controllers\Tenant\AccountController;
use App\Http\Controllers\Tenant\AuthenticatedSessionController;
use App\Http\Controllers\Tenant\BrandingAssetController;
use App\Http\Controllers\Tenant\ContactController;
use App\Http\Controllers\Tenant\ContactImportController;
use App\Http\Controllers\Tenant\ContactNoteController;
use App\Http\Controllers\Tenant\DashboardController;
use App\Http\Controllers\Tenant\ImpersonationController;
use App\Http\Controllers\Tenant\UserController;
use App\Http\Controllers\Tenant\UserImpersonationController;
use App\Http\Middleware\EnforceImpersonationLimit;
use App\Http\Middleware\EnsureTenantIsActive;
use App\Http\Middleware\PreventWhileImpersonating;
use App\Http\Middleware\RejectInactiveTenant;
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
// RejectInactiveTenant runs first: a provisioning or failed tenant has no
// database to open, and these routes answer 404 instead of the file.
// No session: a public cache must not store a Set-Cookie response.
Route::middleware([
    RejectInactiveTenant::class,
    InitializeTenancyByDomain::class,
    PreventAccessFromCentralDomains::class,
])->group(function () {
    Route::get('branding/logo', [BrandingAssetController::class, 'logo'])->name('tenant.branding.logo');
    Route::get('branding/favicon', [BrandingAssetController::class, 'favicon'])->name('tenant.branding.favicon');
});

// Stop stays out of EnsureTenantIsActive. A tenant suspended after the
// session started must still be able to end the impersonation.
Route::middleware([
    'web',
    RejectInactiveTenant::class,
    InitializeTenancyByDomain::class,
    PreventAccessFromCentralDomains::class,
    UseTenantGuard::class,
])->group(function () {
    Route::post('impersonation/stop', [ImpersonationController::class, 'stop'])
        ->name('tenant.impersonation.stop');
});

Route::middleware([
    'web',
    RejectInactiveTenant::class,
    InitializeTenancyByDomain::class,
    PreventAccessFromCentralDomains::class,
    // After the tenant is known, and before guest or auth middleware,
    // so a suspended account cannot open login or stay signed in.
    EnsureTenantIsActive::class,
    // Before the session is saved, including on login. See UseTenantGuard.
    UseTenantGuard::class,
])->name('tenant.')->group(function () {
    Route::get('/', fn () => redirect()->route('tenant.dashboard'));

    // Not guest and not auth. A central admin's browser has no tenant
    // session yet. The token is what signs them in.
    Route::get('impersonate/{token}', [ImpersonationController::class, 'redeem'])
        ->name('impersonate');

    Route::middleware('guest:tenant')->group(function () {
        Route::get('login', [AuthenticatedSessionController::class, 'create'])->name('login');
        Route::post('login', [AuthenticatedSessionController::class, 'store']);
    });

    // auth:tenant selects the tenant guard again once someone is signed in,
    // which is what Gate reads for the policies on these routes.
    // The limit runs after auth, so only a signed-in impersonation is checked.
    Route::middleware(['auth:tenant', EnforceImpersonationLimit::class])->group(function () {
        Route::get('dashboard', DashboardController::class)->name('dashboard');
        Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

        // {contact} is bound from this tenant's database without visibleTo.
        // A private contact owned by someone else still reaches the policy
        // and returns 403. An id that is not in this tenant is 404.
        // Returning 404 for a private contact is a possible later hardening.
        Route::get('contacts', [ContactController::class, 'index'])->name('contacts.index');
        Route::get('contacts/create', [ContactController::class, 'create'])->name('contacts.create');
        Route::post('contacts', [ContactController::class, 'store'])->name('contacts.store');
        Route::get('contacts/{contact}', [ContactController::class, 'show'])->name('contacts.show');
        Route::get('contacts/{contact}/edit', [ContactController::class, 'edit'])->name('contacts.edit');
        Route::put('contacts/{contact}', [ContactController::class, 'update'])->name('contacts.update');
        Route::delete('contacts/{contact}', [ContactController::class, 'destroy'])->name('contacts.destroy');
        Route::post('contacts/{contact}/notes', [ContactNoteController::class, 'store'])->name('contacts.notes.store');
        Route::put('contacts/{contact}/notes/{note}', [ContactNoteController::class, 'update'])->name('contacts.notes.update');
        Route::delete('contacts/{contact}/notes/{note}', [ContactNoteController::class, 'destroy'])->name('contacts.notes.destroy');

        // The upload is stored on this tenant's local disk. ImportContactsJob
        // is queued with the import id, and the worker restores this tenant.
        Route::get('imports', [ContactImportController::class, 'index'])->name('imports.index');
        Route::get('imports/create', [ContactImportController::class, 'create'])->name('imports.create');
        Route::post('imports', [ContactImportController::class, 'store'])->name('imports.store');
        Route::get('imports/sample', [ContactImportController::class, 'sample'])->name('imports.sample');
        Route::get('imports/{import}', [ContactImportController::class, 'show'])->name('imports.show');

        // {user} is bound from this tenant's database. Tenancy is already
        // initialized, so the same numeric id in another tenant is a different row,
        // and an id that exists only there is a 404 here.
        // CSRF comes from the web group. UserPolicy::impersonate is what
        // allows the request. An id missing from this tenant is 404.
        Route::post('users/{user}/impersonate', [UserImpersonationController::class, 'store'])
            ->name('users.impersonate');
        Route::get('users', [UserController::class, 'index'])->name('users.index');
        Route::get('users/create', [UserController::class, 'create'])->name('users.create');
        Route::post('users', [UserController::class, 'store'])->name('users.store');
        Route::get('users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
        Route::put('users/{user}', [UserController::class, 'update'])
            ->middleware(PreventWhileImpersonating::class)
            ->name('users.update');
        Route::put('users/{user}/password', [UserController::class, 'password'])
            ->middleware(PreventWhileImpersonating::class)
            ->name('users.password');
        Route::delete('users/{user}', [UserController::class, 'destroy'])->name('users.destroy');

        // Any signed-in tenant user, and only their own row. A role field
        // is rejected by the form requests.
        Route::get('account', [AccountController::class, 'edit'])->name('account.edit');
        Route::put('account/profile', [AccountController::class, 'updateProfile'])
            ->middleware(PreventWhileImpersonating::class)
            ->name('account.profile.update');
        Route::put('account/password', [AccountController::class, 'updatePassword'])
            ->middleware(PreventWhileImpersonating::class)
            ->name('account.password.update');
    });
});
