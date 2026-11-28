<?php

namespace App\Actions\Tenants;

use App\Models\Domain;
use App\Models\Tenant;
use Illuminate\Validation\ValidationException;

class RemoveDomain
{
    public function __invoke(Tenant $tenant, Domain $domain): void
    {
        if ((string) $domain->tenant_id !== (string) $tenant->getTenantKey()) {
            throw ValidationException::withMessages([
                'domain' => 'That domain does not belong to this tenant.',
            ]);
        }

        if ($tenant->domains()->count() <= 1) {
            throw ValidationException::withMessages([
                'domain' => 'The last domain cannot be removed.',
            ]);
        }

        if ($domain->is_primary) {
            throw ValidationException::withMessages([
                'domain' => 'Make another domain primary before removing this one.',
            ]);
        }

        $domain->delete();
    }
}
