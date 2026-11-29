<?php

namespace App\Http\Controllers\Central;

use App\Actions\Branding\DeleteLink;
use App\Actions\Branding\MoveLink;
use App\Actions\Branding\RemoveBrandAsset;
use App\Actions\Branding\SaveBranding;
use App\Actions\Branding\SaveLink;
use App\Actions\Branding\UploadBrandAsset;
use App\Http\Controllers\Controller;
use App\Http\Requests\Central\MoveLinkRequest;
use App\Http\Requests\Central\SaveBrandingRequest;
use App\Http\Requests\Central\SaveLinkRequest;
use App\Http\Requests\Central\UploadBrandAssetRequest;
use App\Models\Tenant;
use App\Models\TenantLink;
use App\Support\Branding\BrandFiles;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TenantBrandingController extends Controller
{
    public function edit(Tenant $tenant): Response
    {
        $this->authorize('update', $tenant);

        $branding = $tenant->branding;
        $primary = $branding?->primary_color ?? config('branding.defaults.primary_color');
        $accent = $branding?->accent_color ?? config('branding.defaults.accent_color');

        return Inertia::render('Central/Tenants/Branding', [
            'tenant' => [
                'id' => $tenant->id,
                'name' => $tenant->name,
            ],
            'branding' => [
                'app_name' => $branding?->app_name ?? $tenant->name,
                'support_email' => $branding?->support_email ?? '',
                'primary_color' => $primary,
                'accent_color' => $accent,
                'has_logo' => $branding?->logo_path !== null,
                'has_favicon' => $branding?->favicon_path !== null,
                'logo_url' => $this->assetUrl($tenant, 'logo', $branding?->logo_path, $branding?->updated_at?->timestamp),
                'favicon_url' => $this->assetUrl($tenant, 'favicon', $branding?->favicon_path, $branding?->updated_at?->timestamp),
            ],
            'links' => [
                'sidebar' => $this->links($tenant, 'sidebar'),
                'footer' => $this->links($tenant, 'footer'),
            ],
            'limits' => config('branding.limits'),
            'icons' => config('branding.icons'),
            'assets' => [
                'logo' => [
                    'extensions' => config('branding.assets.logo.extensions'),
                    'max_kilobytes' => config('branding.assets.logo.max_kilobytes'),
                ],
                'favicon' => [
                    'extensions' => config('branding.assets.favicon.extensions'),
                    'max_kilobytes' => config('branding.assets.favicon.max_kilobytes'),
                ],
            ],
        ]);
    }

    public function update(SaveBrandingRequest $request, Tenant $tenant, SaveBranding $saveBranding): RedirectResponse
    {
        $this->authorize('update', $tenant);

        $saveBranding($tenant, $request->validated());

        return redirect()
            ->route('central.tenants.branding.edit', $tenant)
            ->with('success', 'Branding saved.');
    }

    public function storeAsset(UploadBrandAssetRequest $request, Tenant $tenant, string $kind, UploadBrandAsset $upload): RedirectResponse
    {
        $this->authorize('update', $tenant);

        $upload($tenant, $kind, $request->file('file'));

        return redirect()
            ->route('central.tenants.branding.edit', $tenant)
            ->with('success', ucfirst($kind).' updated.');
    }

    public function destroyAsset(Tenant $tenant, string $kind, RemoveBrandAsset $remove): RedirectResponse
    {
        $this->authorize('update', $tenant);

        $remove($tenant, $kind);

        return redirect()
            ->route('central.tenants.branding.edit', $tenant)
            ->with('success', ucfirst($kind).' removed.');
    }

    public function showAsset(Tenant $tenant, string $kind, BrandFiles $files): StreamedResponse
    {
        $this->authorize('update', $tenant);

        $branding = $tenant->branding;
        $path = $kind === 'logo' ? $branding?->logo_path : $branding?->favicon_path;

        abort_unless(is_string($path) && $files->owns($tenant, $path), 404);

        return $files->disk()->response($path);
    }

    public function storeLink(SaveLinkRequest $request, Tenant $tenant, SaveLink $saveLink): RedirectResponse
    {
        $this->authorize('update', $tenant);

        $saveLink($tenant, $request->validated());

        return redirect()
            ->route('central.tenants.branding.edit', $tenant)
            ->with('success', 'Link added.');
    }

    public function updateLink(SaveLinkRequest $request, Tenant $tenant, TenantLink $link, SaveLink $saveLink): RedirectResponse
    {
        $this->authorize('update', $tenant);

        $saveLink($tenant, $request->validated(), $link);

        return redirect()
            ->route('central.tenants.branding.edit', $tenant)
            ->with('success', 'Link updated.');
    }

    public function destroyLink(Tenant $tenant, TenantLink $link, DeleteLink $deleteLink): RedirectResponse
    {
        $this->authorize('update', $tenant);

        $deleteLink($tenant, $link);

        return redirect()
            ->route('central.tenants.branding.edit', $tenant)
            ->with('success', 'Link removed.');
    }

    public function moveLink(MoveLinkRequest $request, Tenant $tenant, TenantLink $link, MoveLink $moveLink): RedirectResponse
    {
        $this->authorize('update', $tenant);

        $moveLink($tenant, $link, $request->validated('direction'));

        return redirect()
            ->route('central.tenants.branding.edit', $tenant)
            ->with('success', 'Link moved.');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function links(Tenant $tenant, string $type): array
    {
        $relation = $type === 'sidebar' ? 'sidebarLinks' : 'footerLinks';

        return $tenant->{$relation}()->get()->map(function (TenantLink $link) use ($type) {
            $row = [
                'id' => $link->id,
                'label' => $link->label,
                'url' => $link->url,
            ];

            if ($type === 'sidebar') {
                $row['icon'] = $link->icon;
            }

            return $row;
        })->all();
    }

    private function assetUrl(Tenant $tenant, string $kind, ?string $path, ?int $version): ?string
    {
        if ($path === null) {
            return null;
        }

        return route('central.tenants.branding.assets.show', [$tenant, $kind]).'?v='.$version;
    }
}
