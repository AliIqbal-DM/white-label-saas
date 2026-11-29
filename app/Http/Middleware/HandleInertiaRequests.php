<?php

namespace App\Http\Middleware;

use App\Support\Branding\TenantBrandingResolver;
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
            'auth' => fn () => [
                'user' => $this->sharedUser($request),
            ],
            'flash' => fn () => $this->sharedFlash($request),
            'branding' => fn () => $this->sharedBranding(),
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
