<?php

namespace App\Support\Branding;

use App\Enums\LinkType;
use App\Models\Tenant;
use App\Models\TenantBranding;
use App\Models\TenantLink;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * One plain branding array for a tenant. Defaults stand in when there is no row.
 * The app name falls back to the tenant name, which is why a rename clears the cache.
 */
class TenantBrandingResolver
{
    public function __construct(private BrandingCache $cache) {}

    /**
     * @return array<string, mixed>
     */
    public function current(): array
    {
        if (! tenancy()->initialized) {
            throw new RuntimeException('Tenancy is not initialized.');
        }

        /** @var Tenant $tenant */
        $tenant = tenant();

        return $this->forTenant($tenant);
    }

    /**
     * @return array<string, mixed>
     */
    public function forTenant(Tenant $tenant): array
    {
        $cached = $this->cache->get($tenant);

        if ($cached !== null) {
            return $cached;
        }

        $resolved = $this->resolve($tenant);
        $this->cache->put($tenant, $resolved);

        return $resolved;
    }

    /**
     * @return array<string, mixed>
     */
    private function resolve(Tenant $tenant): array
    {
        $branding = $tenant->branding()->first();
        $primary = $branding?->primary_color ?? config('branding.defaults.primary_color');
        $accent = $branding?->accent_color ?? config('branding.defaults.accent_color');

        return [
            'app_name' => $branding?->app_name ?? $tenant->name,
            'logo_version' => $this->assetVersion($branding, $branding?->logo_path),
            'favicon_version' => $this->assetVersion($branding, $branding?->favicon_path),
            'has_logo' => $branding?->logo_path !== null,
            'has_favicon' => $branding?->favicon_path !== null,
            'primary_color' => $primary,
            'accent_color' => $accent,
            'primary_contrast' => $this->contrast($primary),
            'support_email' => $branding?->support_email,
            'sidebar_links' => $this->links($tenant, LinkType::Sidebar),
            'footer_links' => $this->links($tenant, LinkType::Footer),
        ];
    }

    /**
     * Changes when the branding row is saved, so a new upload gets a new ?v=.
     */
    private function assetVersion(?TenantBranding $branding, ?string $path): ?string
    {
        if ($path === null || $branding?->updated_at === null) {
            return null;
        }

        return sha1($branding->updated_at->toJSON());
    }

    /**
     * Black or white text, whichever has the stronger contrast on this colour.
     */
    private function contrast(string $hex): string
    {
        $red = hexdec(substr($hex, 1, 2));
        $green = hexdec(substr($hex, 3, 2));
        $blue = hexdec(substr($hex, 5, 2));

        $linear = function (int $channel): float {
            $color = $channel / 255;

            if ($color <= 0.04045) {
                return $color / 12.92;
            }

            return (($color + 0.055) / 1.055) ** 2.4;
        };

        $luminance = (0.2126 * $linear($red))
            + (0.7152 * $linear($green))
            + (0.0722 * $linear($blue));

        $againstWhite = 1.05 / ($luminance + 0.05);
        $againstBlack = ($luminance + 0.05) / 0.05;

        return $againstBlack >= $againstWhite ? 'black' : 'white';
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function links(Tenant $tenant, LinkType $type): array
    {
        $relation = $type === LinkType::Sidebar ? 'sidebarLinks' : 'footerLinks';

        /** @var Collection<int, TenantLink> $links */
        $links = $tenant->{$relation}()->get();

        return $links->map(function (TenantLink $link) use ($type) {
            $row = [
                'label' => $link->label,
                'url' => $link->url,
            ];

            if ($type === LinkType::Sidebar) {
                $row['icon'] = $link->icon;
            }

            return $row;
        })->all();
    }
}
