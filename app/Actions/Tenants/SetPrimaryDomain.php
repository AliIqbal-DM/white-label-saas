<?php

namespace App\Actions\Tenants;

use App\Models\Domain;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SetPrimaryDomain
{
    public function __invoke(Tenant $tenant, Domain $domain): Domain
    {
        if ((string) $domain->tenant_id !== (string) $tenant->getTenantKey()) {
            throw ValidationException::withMessages([
                'domain' => 'That domain does not belong to this tenant.',
            ]);
        }

        // Unset and set stay in one transaction so a tenant never has two
        // primary domains, or none, if the request stops halfway.
        DB::connection($domain->getConnectionName())->transaction(function () use ($tenant, $domain) {
            $tenant->domains()->whereKeyNot($domain->getKey())->update([
                'is_primary' => false,
            ]);

            $domain->update([
                'is_primary' => true,
            ]);
        });

        return $domain->refresh();
    }
}
