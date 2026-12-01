<?php

namespace App\Http\Middleware;

use App\Models\AuditEvent;
use App\Models\CentralAdmin;
use App\Models\ImpersonationLog;
use App\Models\User;
use App\Support\Branding\TenantBrandingResolver;
use App\Support\Impersonation;
use App\Support\TenantArea;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        // This middleware runs before EnsureTenantIsActive and before the
        // session starts (see bootstrap/app.php). A suspended tenant returns
        // its page from that check, so these closures are already registered
        // and run when the response is built. Reading the session or the
        // tenant here, instead of inside the closure, would be too early.
        return [
            'errors' => Inertia::always(fn () => $this->resolveValidationErrors($request)),
            'context' => fn () => tenancy()->initialized ? 'tenant' : 'central',
            // Null outside /admin and /app. This follows the route name,
            // not the signed-in role, so a refused visit still names the area.
            'area' => fn () => tenancy()->initialized ? TenantArea::current() : null,
            'auth' => fn () => [
                'user' => $this->sharedUser($request),
                // The sidebar reads this. UserPolicy is what actually allows
                // or refuses the request, including when the flag is wrong.
                'abilities' => $this->sharedAbilities($request),
            ],
            'flash' => fn () => $this->sharedFlash($request),
            'branding' => fn () => $this->sharedBranding(),
            // A closure, evaluated when the response is built. share() itself
            // runs before the session starts. Inertia::lazy() would omit this
            // on the first visit, and the banner would be missing.
            'impersonation' => fn () => $this->sharedImpersonation($request),
        ];
    }

    /**
     * Null when nobody is impersonating. The banner reads the target's
     * name and role from the signed-in tenant user, and the impersonator's
     * name from the session record.
     *
     * @return array{name: string|null, role: mixed, impersonator: string|null}|null
     */
    private function sharedImpersonation(Request $request): ?array
    {
        if (! tenancy()->initialized || ! Impersonation::active()) {
            return null;
        }

        $user = $request->user('tenant');
        $role = $user?->role;

        return [
            'name' => $user?->name,
            'role' => $role instanceof \BackedEnum ? $role->value : $role,
            'impersonator' => Impersonation::current()['impersonator_name'] ?? null,
        ];
    }

    /**
     * @return array{name: string, email: string, role: mixed}|null
     */
    private function sharedUser(Request $request): ?array
    {
        if (! $request->hasSession()) {
            return null;
        }

        $user = tenancy()->initialized
            ? $request->user('tenant')
            : $request->user('central');

        if ($user === null) {
            return null;
        }

        return [
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role instanceof \BackedEnum ? $user->role->value : $user->role,
        ];
    }

    /**
     * A central session on a tenant host has no tenant user, so users stays
     * false and the Users link is not built. The audit log is a central
     * page, so auditLog stays false on a tenant host. The suspended page is
     * rendered before the session starts, and this closure must not touch it.
     *
     * @return array{users: bool, auditLog: bool}
     */
    private function sharedAbilities(Request $request): array
    {
        if (! $request->hasSession()) {
            return [
                'users' => false,
                'auditLog' => false,
            ];
        }

        if (! tenancy()->initialized) {
            $admin = $request->user('central');

            return [
                'users' => false,
                'auditLog' => $admin instanceof CentralAdmin && (
                    $admin->can('viewAny', ImpersonationLog::class)
                    || $admin->can('viewAny', AuditEvent::class)
                ),
            ];
        }

        $user = $request->user('tenant');

        return [
            'users' => $user instanceof User && $user->can('viewAny', User::class),
            'auditLog' => false,
        ];
    }

    /**
     * @return array{success: mixed, error: mixed}
     */
    private function sharedFlash(Request $request): array
    {
        if (! $request->hasSession()) {
            return [
                'success' => null,
                'error' => null,
            ];
        }

        return [
            'success' => $request->session()->get('success'),
            'error' => $request->session()->get('error'),
        ];
    }

    /**
     * Null on the central domain. Relative asset URLs stay on the tenant
     * host that rendered the page, so the platform domain is not embedded.
     *
     * @return array<string, mixed>|null
     */
    private function sharedBranding(): ?array
    {
        if (! tenancy()->initialized) {
            return null;
        }

        $branding = app(TenantBrandingResolver::class)->current();

        $branding['logo_url'] = $branding['has_logo']
            ? '/branding/logo?v='.$branding['logo_version']
            : null;
        $branding['favicon_url'] = $branding['has_favicon']
            ? '/branding/favicon?v='.$branding['favicon_version']
            : null;

        return $branding;
    }
}
