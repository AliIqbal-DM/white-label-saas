<?php

namespace App\Actions\Tenants;

use App\Models\Tenant;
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

        $tenant->delete();
    }
}
