<?php

namespace App\Actions\Tenants;

use App\Models\Domain;
use App\Models\Tenant;
use App\Rules\UniqueDomain;
use App\Rules\ValidTenantDomain;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class AddDomain
{
    use InsertsDomain;

    public function __construct(private SetPrimaryDomain $setPrimaryDomain) {}

    public function __invoke(Tenant $tenant, string $domain, bool $isPrimary): Domain
    {
        $domain = ValidTenantDomain::normalize($domain);

        Validator::make(
            ['domain' => $domain],
            ['domain' => ['required', 'string', new ValidTenantDomain, new UniqueDomain]],
        )->validate();

        $hasPrimary = $tenant->domains()->where('is_primary', true)->exists();

        if (! $isPrimary && ! $hasPrimary) {
            throw ValidationException::withMessages([
                'domain' => 'The first domain must be primary.',
            ]);
        }

        $created = $this->insertDomain($tenant, $domain, ! $hasPrimary);

        if ($isPrimary && $hasPrimary) {
            return $this->setPrimaryDomain->__invoke($tenant, $created);
        }

        return $created;
    }
}
