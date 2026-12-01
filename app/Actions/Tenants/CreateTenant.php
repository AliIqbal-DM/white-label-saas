<?php

namespace App\Actions\Tenants;

use App\Enums\TenantStatus;
use App\Http\Requests\Central\SaveBrandingRequest;
use App\Http\Requests\Central\TenantWizardRules;
use App\Jobs\ProvisionTenantJob;
use App\Models\Tenant;
use App\Rules\ValidTenantDomain;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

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
    public function __invoke(string $id, string $name, array $domains, array $admin, ?array $branding = null, bool $queue = true): Tenant
    {
        // The caller chooses the id. It is not derived from the name, because
        // the id names the database and cannot be changed later.
        $id = trim($id);
        $name = trim($name);
        $domains = $this->normalizeDomains($domains);
        $branding = $branding === null ? null : SaveBrandingRequest::normalize($branding);

        $this->validate($id, $name, $domains, $admin, $branding);

        // This transaction is possible now because CREATE DATABASE no longer
        // happens in the request (MySQL commits DDL immediately).
        $tenant = DB::transaction(function () use ($id, $name, $domains, $admin, $branding) {
            $tenant = Tenant::create([
                'id' => $id,
                'name' => $name,
                'status' => TenantStatus::Provisioning,
                'provisioning_step' => null,
            ]);

            foreach ($domains as $domain) {
                $this->insertDomain($tenant, $domain['domain'], $domain['is_primary']);
            }

            // The wizard hashes the password before it calls this action.
            // The seeder still passes the demo password. A value that is
            // not already a hash is hashed here. The queued job is given
            // the tenant id only.
            $tenant->provisioning = [
                'admin_name' => $admin['name'],
                'admin_email' => $admin['email'],
                'admin_password' => $this->passwordHash($admin['password']),
                'branding' => $branding,
            ];
            $tenant->save();

            return $tenant;
        });

        if ($queue) {
            ProvisionTenantJob::dispatch($tenant->getTenantKey())->afterCommit();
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

    private function passwordHash(string $password): string
    {
        if (Hash::isHashed($password)) {
            return $password;
        }

        return Hash::make($password);
    }
}
