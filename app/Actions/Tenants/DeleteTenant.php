<?php

namespace App\Actions\Tenants;

use App\Models\Tenant;
use App\Support\Branding\BrandingCache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class DeleteTenant
{
    public function __invoke(Tenant $tenant, string $confirmation): void
    {
        if ($confirmation !== $tenant->name) {
            throw ValidationException::withMessages([
                'name' => 'Type the tenant name exactly to confirm deletion.',
            ]);
        }

        if (tenancy()->initialized) {
            tenancy()->end();
        }

        $prefix = (string) config('tenancy.database.prefix');
        $database = $tenant->database()->getName();

        // Deleting the model asks the package to drop the tenant database.
        if (! str_starts_with($prefix, 'wl_') || ! str_starts_with($database, $prefix)) {
            throw new RuntimeException("Refusing to drop database [{$database}].");
        }

        $directory = (string) $tenant->getTenantKey();

        // The cached branding array would outlive the row. Forget it on the
        // same untagged key a tenant request reads. See BrandingCache.
        app(BrandingCache::class)->forget($tenant);
        $tenant->delete();

        // Files sit on the central branding disk, so the database cascade
        // does not remove them. The directory name is the tenant id.
        if ($directory !== '' && ! str_contains($directory, '/') && ! str_contains($directory, '\\') && ! str_contains($directory, '..')) {
            Storage::disk('branding')->deleteDirectory($directory);
        }
    }
}
