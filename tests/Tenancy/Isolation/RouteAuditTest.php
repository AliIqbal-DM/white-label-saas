<?php

namespace Tests\Tenancy\Isolation;

use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Support\Facades\Route;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Tenancy\TenantTestCase;

/**
 * Every route is behind auth:central or auth:tenant, or named here.
 * A new route that is neither fails this test.
 */
class RouteAuditTest extends TenantTestCase
{
    public function test_every_route_is_authenticated_or_explicitly_public(): void
    {
        $routes = Route::getRoutes();
        $this->assertGreaterThan(0, count($routes));

        $public = $this->publicRoutes();
        $seen = [];

        foreach ($routes as $route) {
            $domain = $route->domain();
            // Resolved, so middleware inside a group counts. Horizon's routes
            // carry auth:central through its "horizon" group.
            $middleware = Route::gatherRouteMiddleware($route);
            $name = (string) $route->getName();
            $central = $this->isCentral($name, $domain);
            $tenant = $this->isTenant($name, $middleware);

            if (str_starts_with($name, 'central')) {
                $this->assertNotNull($domain, "Central route [{$name} {$route->uri()}] has no domain constraint.");
                $this->assertContains(
                    $domain,
                    config('tenancy.central_domains'),
                    "Central route [{$name}] is not limited to a central domain.",
                );
            }

            if ($tenant) {
                $this->assertTrue(
                    $this->hasMiddleware($middleware, InitializeTenancyByDomain::class),
                    "Tenant route [{$name} {$route->uri()}] does not initialize tenancy.",
                );
            }

            $guard = $central ? 'central' : ($tenant ? 'tenant' : null);

            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $key = $method.' '.($domain ?? '*').' '.$route->uri();
                $seen[] = $key;
                $allowed = in_array($key, $public, true);
                $authenticated = $guard === null
                    ? $this->hasGuard($middleware, 'central') || $this->hasGuard($middleware, 'tenant')
                    : $this->hasGuard($middleware, $guard);

                $this->assertTrue(
                    $authenticated || $allowed,
                    "Unprotected route [{$key}]. Add auth, or add it to the public allowlist on purpose.",
                );
            }
        }

        foreach ($public as $key) {
            $this->assertContains($key, $seen, "Allowlisted route [{$key}] is not registered.");
        }
    }

    private function isCentral(string $name, ?string $domain): bool
    {
        return str_starts_with($name, 'central')
            || ($domain !== null && in_array($domain, config('tenancy.central_domains'), true));
    }

    /**
     * @param  list<string>  $middleware
     */
    private function isTenant(string $name, array $middleware): bool
    {
        return str_starts_with($name, 'tenant.')
            || $this->hasMiddleware($middleware, InitializeTenancyByDomain::class)
            || $this->hasMiddleware($middleware, PreventAccessFromCentralDomains::class);
    }

    /**
     * @param  list<string>  $middleware
     */
    private function hasGuard(array $middleware, string $guard): bool
    {
        foreach ($middleware as $entry) {
            if ($entry === 'auth:'.$guard || str_ends_with($entry, 'Authenticate:'.$guard)) {
                return true;
            }

            if ($entry === Authenticate::class.':'.$guard) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $middleware
     */
    private function hasMiddleware(array $middleware, string $class): bool
    {
        foreach ($middleware as $entry) {
            if ($entry === $class || str_starts_with($entry, $class.':')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Intentionally public. Logout stays off this list: it is behind auth.
     *
     * @return list<string>
     */
    private function publicRoutes(): array
    {
        $routes = [
            // Redirects to a page that requires auth.
            'GET * /',
            'GET * login',
            'POST * login',
            'GET * impersonate/{token}',
            'GET * branding/logo',
            'GET * branding/favicon',
            'POST * impersonation/stop',
            // Framework. /up is the health check. tenancy/assets is Stancl's
            // public asset route and still initializes tenancy. The local
            // disk does not serve files, so storage/{path} is not registered.
            'GET * up',
            'GET * tenancy/assets/{path?}',
        ];

        foreach (config('tenancy.central_domains') as $domain) {
            $routes[] = 'GET '.$domain.' /';
            $routes[] = 'GET '.$domain.' login';
            $routes[] = 'POST '.$domain.' login';
        }

        return $routes;
    }
}
