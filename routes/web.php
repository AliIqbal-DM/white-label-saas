<?php

use App\Http\Controllers\Central\AuditEventController;
use App\Http\Controllers\Central\AuthenticatedSessionController;
use App\Http\Controllers\Central\DashboardController;
use App\Http\Controllers\Central\ImpersonationLogController;
use App\Http\Controllers\Central\TenantBrandingController;
use App\Http\Controllers\Central\TenantController;
use App\Http\Controllers\Central\TenantCreateController;
use App\Http\Controllers\Central\TenantCredentialController;
use App\Http\Controllers\Central\TenantDomainController;
use App\Http\Controllers\Central\TenantProvisioningController;
use App\Http\Controllers\Central\TenantStatusController;
use App\Http\Controllers\Central\TenantUserImpersonationController;
use Illuminate\Support\Facades\Route;

/*
| These routes match only the central domain. Other hosts fall through to
| routes/tenant.php, which initializes tenancy. Without this constraint the
| welcome route would match every host, and unknown domains would not 404.
*/

foreach (config('tenancy.central_domains') as $domain) {
    Route::domain($domain)
        ->name('central.')
        ->group(function () {
            Route::get('/', fn () => redirect()->route('central.dashboard'));

            Route::middleware('guest:central')->group(function () {
                Route::get('login', [AuthenticatedSessionController::class, 'create'])->name('login');
                Route::post('login', [AuthenticatedSessionController::class, 'store']);
            });

            Route::middleware('auth:central')->group(function () {
                Route::get('dashboard', DashboardController::class)->name('dashboard');
                Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

                // Read-only. ImpersonationLogPolicy allows a super admin.
                // No update or delete route is registered.
                Route::get('impersonations', [ImpersonationLogController::class, 'index'])->name('impersonations.index');
                Route::get('audit-events', [AuditEventController::class, 'index'])->name('audit-events.index');

                Route::get('tenants', [TenantController::class, 'index'])->name('tenants.index');
                Route::get('tenants/create', [TenantCreateController::class, 'create'])->name('tenants.create');
                Route::post('tenants/create/validate', [TenantCreateController::class, 'validateStep'])->name('tenants.create.validate');
                Route::post('tenants', [TenantCreateController::class, 'store'])->name('tenants.store');
                Route::get('tenants/{tenant}/edit', [TenantController::class, 'edit'])->name('tenants.edit');
                Route::post('tenants/{tenant}/suspend', [TenantStatusController::class, 'suspend'])->name('tenants.suspend');
                Route::post('tenants/{tenant}/provisioning/retry', [TenantProvisioningController::class, 'retry'])->name('tenants.provisioning.retry');
                Route::post('tenants/{tenant}/reactivate', [TenantStatusController::class, 'reactivate'])->name('tenants.reactivate');
                Route::put('tenants/{tenant}', [TenantController::class, 'update'])->name('tenants.update');
                Route::delete('tenants/{tenant}', [TenantController::class, 'destroy'])->name('tenants.destroy');

                Route::post('tenants/{tenant}/domains', [TenantDomainController::class, 'store'])->name('tenants.domains.store');
                Route::delete('tenants/{tenant}/domains/{domain}', [TenantDomainController::class, 'destroy'])
                    ->name('tenants.domains.destroy')
                    ->scopeBindings();
                Route::post('tenants/{tenant}/domains/{domain}/primary', [TenantDomainController::class, 'setPrimary'])
                    ->name('tenants.domains.primary')
                    ->scopeBindings();
                Route::get('tenants/{tenant}/branding', [TenantBrandingController::class, 'edit'])->name('tenants.branding.edit');
                Route::put('tenants/{tenant}/branding', [TenantBrandingController::class, 'update'])->name('tenants.branding.update');
                Route::post('tenants/{tenant}/branding/links', [TenantBrandingController::class, 'storeLink'])->name('tenants.branding.links.store');
                Route::put('tenants/{tenant}/branding/links/{link}', [TenantBrandingController::class, 'updateLink'])
                    ->name('tenants.branding.links.update')
                    ->scopeBindings();
                Route::delete('tenants/{tenant}/branding/links/{link}', [TenantBrandingController::class, 'destroyLink'])
                    ->name('tenants.branding.links.destroy')
                    ->scopeBindings();
                Route::post('tenants/{tenant}/branding/links/{link}/move', [TenantBrandingController::class, 'moveLink'])
                    ->name('tenants.branding.links.move')
                    ->scopeBindings();
                Route::post('tenants/{tenant}/branding/{kind}', [TenantBrandingController::class, 'storeAsset'])
                    ->name('tenants.branding.assets.store')
                    ->whereIn('kind', ['logo', 'favicon']);
                Route::delete('tenants/{tenant}/branding/{kind}', [TenantBrandingController::class, 'destroyAsset'])
                    ->name('tenants.branding.assets.destroy')
                    ->whereIn('kind', ['logo', 'favicon']);
                Route::get('tenants/{tenant}/branding/{kind}', [TenantBrandingController::class, 'showAsset'])
                    ->name('tenants.branding.assets.show')
                    ->whereIn('kind', ['logo', 'favicon']);

                Route::post('tenants/{tenant}/users/{user}/impersonate', [TenantUserImpersonationController::class, 'store'])
                    ->name('tenants.users.impersonate');

                Route::post('tenants/{tenant}/credentials/reveal', [TenantCredentialController::class, 'reveal'])
                    ->name('tenants.credentials.reveal');
                Route::post('tenants/{tenant}/credentials/reset', [TenantCredentialController::class, 'reset'])
                    ->name('tenants.credentials.reset');

                Route::get('tenants/{tenant}', [TenantController::class, 'show'])->name('tenants.show');
            });
        });
}
