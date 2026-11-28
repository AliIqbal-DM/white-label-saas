<?php

namespace App\Actions\Tenants;

use App\Models\Domain;
use App\Models\Tenant;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;
use Stancl\Tenancy\Exceptions\DomainOccupiedByOtherTenantException;

/**
 * Inserts one domain row and turns a uniqueness race into a validation error.
 * The package checks occupancy before insert, and the unique index catches
 * the request that lands between that check and the write.
 */
trait InsertsDomain
{
    protected function insertDomain(Tenant $tenant, string $domain, bool $isPrimary): Domain
    {
        try {
            return $tenant->domains()->create([
                'domain' => $domain,
                'is_primary' => $isPrimary,
            ]);
        } catch (UniqueConstraintViolationException|DomainOccupiedByOtherTenantException) {
            throw ValidationException::withMessages([
                'domain' => 'The domain has already been taken.',
            ]);
        }
    }
}
