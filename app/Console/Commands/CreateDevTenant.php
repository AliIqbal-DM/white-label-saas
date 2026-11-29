<?php

namespace App\Console\Commands;

use App\Actions\Tenants\CreateTenant;
use App\Exceptions\TenantProvisioningException;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

/**
 * Dev helper. Creates a tenant database, a primary domain, and one admin user.
 */
class CreateDevTenant extends Command
{
    protected $signature = 'tenant:create-dev {name} {domain}';

    protected $description = 'Dev helper that creates a tenant, its primary domain, and an admin user';

    public function handle(CreateTenant $createTenant): int
    {
        $prefix = (string) config('tenancy.database.prefix');

        if (! str_starts_with($prefix, 'wl_')) {
            $this->error('Refusing to create a tenant database whose prefix is not wl_.');

            return self::FAILURE;
        }

        try {
            $tenant = $createTenant(
                (string) $this->argument('name'),
                [
                    [
                        'domain' => (string) $this->argument('domain'),
                        'is_primary' => true,
                    ],
                ],
                [
                    'name' => 'Admin',
                    'email' => 'admin@example.com',
                    'password' => 'password',
                ],
            );
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $messages) {
                foreach ($messages as $message) {
                    $this->error($message);
                }
            }

            return self::FAILURE;
        } catch (TenantProvisioningException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info("Created {$tenant->database()->getName()} for {$this->argument('domain')}.");

        return self::SUCCESS;
    }
}
