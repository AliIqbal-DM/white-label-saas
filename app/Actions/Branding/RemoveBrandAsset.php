<?php

namespace App\Actions\Branding;

use App\Models\Tenant;
use App\Support\Branding\BrandFiles;
use App\Support\Branding\BrandingCache;
use Illuminate\Validation\ValidationException;

class RemoveBrandAsset
{
    public function __construct(private BrandFiles $files, private BrandingCache $cache) {}

    public function __invoke(Tenant $tenant, string $kind): void
    {
        if (! in_array($kind, ['logo', 'favicon'], true)) {
            throw ValidationException::withMessages([
                'kind' => 'The kind must be logo or favicon.',
            ]);
        }

        $branding = $tenant->branding;

        if ($branding === null) {
            return;
        }

        $column = $kind === 'logo' ? 'logo_path' : 'favicon_path';
        $path = $branding->{$column};

        // Clear the column even when the path is not this tenant's file.
        // delete() itself refuses anything outside {tenant_id}/.
        $branding->update([$column => null]);
        $this->files->delete($tenant, $path);
        $this->cache->forget($tenant);
    }
}
