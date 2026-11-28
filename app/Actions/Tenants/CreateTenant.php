<?php

namespace App\Actions\Tenants;

use App\Enums\TenantRole;
use App\Enums\TenantStatus;
use App\Exceptions\TenantProvisioningException;
use App\Models\Domain;
use App\Models\Tenant;
use App\Models\User;
use App\Rules\UniqueDomain;
use App\Rules\ValidTenantDomain;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Provision a tenant. Each operation in this folder is one step, so the dev
 * command and later controllers call the same code instead of a shared service.
 */
class CreateTenant
{
    use InsertsDomain;

    /**
     * @param  list<array{domain: string, is_primary: bool}>  $domains
     * @param  array{name: string, email: string, password: string}  $admin
     */
    public function __invoke(string $name, array $domains, array $admin): Tenant
    {
        $name = trim($name);
        $domains = $this->normalizeDomains($domains);
        $id = Str::slug($name, '_');

        $this->validate($name, $id, $domains, $admin);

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
                User::query()->create([
                    'name' => $admin['name'],
                    'email' => $admin['email'],
                    'password' => $admin['password'],
                    'role' => TenantRole::Admin,
                ]);
            });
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
     * @param  list<array{domain: string, is_primary: bool}>  $domains
     * @param  array{name?: string, email?: string, password?: string}  $admin
     */
    private function validate(string $name, string $id, array $domains, array $admin): void
    {
        Validator::make(
            [
                'name' => $name,
                'domains' => $domains,
                'admin' => $admin,
            ],
            [
                'name' => ['required', 'string', 'max:255'],
                'domains' => ['required', 'array', 'min:1'],
                'domains.*.domain' => ['required', 'string', new ValidTenantDomain, new UniqueDomain],
                'domains.*.is_primary' => ['boolean'],
                'admin' => ['required', 'array'],
                'admin.name' => ['required', 'string', 'max:255'],
                'admin.email' => ['required', 'string', 'email', 'max:255'],
                'admin.password' => ['required', 'string'],
            ],
        )->validate();

        $normalized = collect($domains)->pluck('domain');

        if ($normalized->duplicates()->isNotEmpty()) {
            throw ValidationException::withMessages([
                'domains' => 'Each domain can only be added once.',
            ]);
        }

        if (collect($domains)->where('is_primary', true)->count() !== 1) {
            throw ValidationException::withMessages([
                'domains' => 'A tenant needs exactly one primary domain.',
            ]);
        }

        if ($id === '' || strlen($id) > 50) {
            throw ValidationException::withMessages([
                'name' => 'The name must produce a tenant id of 1 to 50 characters.',
            ]);
        }

        if (Tenant::query()->whereKey($id)->exists()) {
            throw ValidationException::withMessages([
                'name' => 'A tenant with this name already exists.',
            ]);
        }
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
