<?php

namespace App\Actions\Tenants;

use App\Actions\Branding\SaveBranding;
use App\Enums\TenantRole;
use App\Enums\TenantStatus;
use App\Exceptions\TenantProvisioningException;
use App\Http\Requests\Central\SaveBrandingRequest;
use App\Http\Requests\Central\TenantWizardRules;
use App\Models\Domain;
use App\Models\Tenant;
use App\Models\User;
use App\Rules\ValidTenantDomain;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Provision a tenant. Each operation in this folder is one step, so the
 * wizard, the demo seeder, and the controllers call the same code.
 */
class CreateTenant
{
    use InsertsDomain;

    /**
     * @param  list<array{domain: string, is_primary: bool}>  $domains
     * @param  array{name: string, email: string, password: string}  $admin
     * @param  array{app_name?: string, primary_color?: string, accent_color?: string, support_email?: string|null}|null  $branding
     */
    public function __invoke(string $id, string $name, array $domains, array $admin, ?array $branding = null): Tenant
    {
        // The caller chooses the id. It is not derived from the name, because
        // the id names the database and cannot be changed later.
        $id = trim($id);
        $name = trim($name);
        $domains = $this->normalizeDomains($domains);
        $branding = $branding === null ? null : SaveBrandingRequest::normalize($branding);

        $this->validate($id, $name, $domains, $admin, $branding);

        // CREATE DATABASE commits immediately in MySQL, so a transaction
        // cannot undo a half-built tenant. If a later step fails, delete
        // the tenant (the package drops its database) and any domain rows.
        try {
            $tenant = Tenant::create([
                'id' => $id,
                'name' => $name,
                'status' => TenantStatus::Active,
            ]);

            foreach ($domains as $domain) {
                $this->insertDomain($tenant, $domain['domain'], $domain['is_primary']);
            }

            $tenant->run(function () use ($admin) {
                // Role is not mass-assignable. The first account is an admin
                // because this action sets it, not because the request sent it.
                $user = new User;
                $user->name = $admin['name'];
                $user->email = $admin['email'];
                $user->password = $admin['password'];
                $user->role = TenantRole::Admin;
                $user->save();
            });

            if ($branding !== null) {
                // run() has already ended the tenant context. SaveBranding
                // writes the central branding row with the shared rules.
                app(SaveBranding::class)($tenant, $branding);
            }
        } catch (Throwable $exception) {
            $this->deleteFailedTenant($id);

            if ($exception instanceof ValidationException) {
                throw $exception;
            }

            throw new TenantProvisioningException(
                'The tenant could not be created.',
                previous: $exception,
            );
        }

        return $tenant->fresh();
    }

    /**
     * @param  list<array{domain?: string, is_primary?: bool}>  $domains
     * @return list<array{domain: string, is_primary: bool}>
     */
    private function normalizeDomains(array $domains): array
    {
        return array_map(function ($domain) {
            if (! is_array($domain)) {
                return [
                    'domain' => '',
                    'is_primary' => false,
                ];
            }

            return [
                'domain' => ValidTenantDomain::normalize((string) ($domain['domain'] ?? '')),
                'is_primary' => filter_var($domain['is_primary'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ];
        }, $domains);
    }

    /**
     * The same rule classes as the creation wizard. This action receives
     * full hostnames, so it does not ask for the wizard's row type.
     *
     * @param  list<array{domain: string, is_primary: bool}>  $domains
     * @param  array{name?: string, email?: string, password?: string}  $admin
     * @param  array<string, mixed>|null  $branding
     */
    private function validate(string $id, string $name, array $domains, array $admin, ?array $branding): void
    {
        $input = [
            'id' => $id,
            'name' => $name,
            'domains' => $domains,
            'admin' => $admin,
        ];
        $rules = [
            'id' => TenantWizardRules::idRules(),
            'name' => TenantWizardRules::nameRules(),
            'domains' => TenantWizardRules::domainListRules(),
            'domains.*.domain' => TenantWizardRules::hostnameRules(),
            'domains.*.is_primary' => ['required', 'boolean'],
            ...TenantWizardRules::adminRules(false),
        ];

        if ($branding !== null) {
            $input['branding'] = $branding;
            $rules = [
                ...$rules,
                'branding' => ['required', 'array'],
                ...SaveBrandingRequest::prefixedRules('branding'),
            ];
        }

        Validator::make($input, $rules, [], TenantWizardRules::attributes())->validate();
    }

    private function deleteFailedTenant(string $id): void
    {
        try {
            if (tenancy()->initialized) {
                tenancy()->end();
            }
        } catch (Throwable) {
            // The tenant connection may already be unusable. Still remove the rows.
        }

        try {
            $tenant = Tenant::query()->find($id);

            if ($tenant === null) {
                return;
            }

            $prefix = (string) config('tenancy.database.prefix');
            $database = $tenant->database()->getName();

            if (! str_starts_with($prefix, 'wl_') || ! str_starts_with($database, $prefix)) {
                throw new TenantProvisioningException("Refusing to drop database [{$database}].");
            }

            $tenant->delete();
        } finally {
            // Domain rows cascade with the tenant, but a failed insert can
            // leave one behind when the tenant row is already gone.
            Domain::query()->where('tenant_id', $id)->delete();
        }
    }
}
