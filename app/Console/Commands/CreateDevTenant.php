<?php

namespace App\Console\Commands;

use App\Enums\TenantRole;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Dev helper. Creates a tenant database, a domain, and one admin user.
 */
class CreateDevTenant extends Command
{
    protected $signature = 'tenant:create-dev {name} {domain}';

    protected $description = 'Dev helper that creates a tenant, its domain, and an admin user';

    public function handle(): int
    {
        $prefix = (string) config('tenancy.database.prefix');

        if (! str_starts_with($prefix, 'wl_')) {
            $this->error('Refusing to create a tenant database whose prefix is not wl_.');

            return self::FAILURE;
        }

        $id = Str::slug((string) $this->argument('name'), '_');

        if ($id === '' || strlen($id) > 50) {
            $this->error('The tenant id must be 1 to 50 characters after slugifying the name.');

            return self::FAILURE;
        }

        if (Tenant::query()->find($id)) {
            $this->error("Tenant [{$id}] already exists.");

            return self::FAILURE;
        }

        $tenant = Tenant::create(['id' => $id]);
        $tenant->domains()->create([
            'domain' => $this->argument('domain'),
        ]);

        $tenant->run(function () {
            User::query()->create([
                'name' => 'Admin',
                'email' => 'admin@example.com',
                'password' => 'password',
                'role' => TenantRole::Admin,
            ]);
        });

        $this->info("Created {$tenant->database()->getName()} for {$this->argument('domain')}.");

        return self::SUCCESS;
    }
}
