<?php

use App\Http\Middleware\EnsureTenantIsActive;
use App\Http\Middleware\EnsureTenantRole;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RejectInactiveTenant;
use App\Http\Middleware\UseTenantGuard;
use App\Models\User;
use App\Support\TenantArea;
use Illuminate\Auth\Middleware\Authorize;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Contracts\Session\Middleware\AuthenticatesSessions;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Middleware\ThrottleRequestsWithRedis;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Inertia\Inertia;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        // Auth middleware runs after tenancy is initialized, so this flag is
        // already set when a guest is sent to a login page.
        $middleware->redirectGuestsTo(function () {
            return tenancy()->initialized
                ? route('tenant.login')
                : route('central.login');
        });

        $middleware->redirectUsersTo(function () {
            if (! tenancy()->initialized) {
                return route('central.dashboard');
            }

            $user = auth('tenant')->user();

            return $user instanceof User
                ? TenantArea::homeFor($user)
                : route('tenant.admin.dashboard');
        });

        // The route groups use the alias. The class is in the priority list
        // below, after auth and before model binding, so a user does not
        // learn whether an admin-only id exists. Sorting sees the class:
        // the alias is resolved before the priority list is applied.
        $middleware->alias([
            'tenant.role' => EnsureTenantRole::class,
        ]);

        // Sessions use the database driver and the current default connection.
        // Tenancy has to be initialized before StartSession, or a tenant request
        // reads and writes the central sessions table instead of its own database.
        $middleware->priority([
            HandlePrecognitiveRequests::class,
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            PreventAccessFromCentralDomains::class,
            // Before tenancy starts. A provisioning or failed tenant is
            // answered from the central row, and its database is not opened.
            RejectInactiveTenant::class,
            InitializeTenancyByDomain::class,
            // Before the suspension check, which returns a page without
            // calling further middleware, and before the session starts.
            // Shared props are closures and run when that page is built.
            HandleInertiaRequests::class,
            EnsureTenantIsActive::class,
            // Before the session starts, so the row is saved with the
            // tenant user's id. See UseTenantGuard.
            UseTenantGuard::class,
            StartSession::class,
            ShareErrorsFromSession::class,
            AuthenticatesRequests::class,
            // After auth, before SubstituteBindings. Guards the whole area.
            EnsureTenantRole::class,
            ThrottleRequests::class,
            ThrottleRequestsWithRedis::class,
            AuthenticatesSessions::class,
            SubstituteBindings::class,
            Authorize::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Tenant 403s use the branded page. Central keeps Laravel's 403.
        // A suspended tenant returns its own response and does not pass through here.
        $exceptions->render(function (HttpException $exception, Request $request) {
            if ($exception->getStatusCode() !== 403 || ! tenancy()->initialized) {
                return null;
            }

            $user = $request->user('tenant');

            return Inertia::render('Tenant/Forbidden', [
                'dashboardUrl' => $user instanceof User
                    ? TenantArea::homeFor($user)
                    : route('tenant.login'),
            ])->toResponse($request)->setStatusCode(403);
        });
    })->create();
