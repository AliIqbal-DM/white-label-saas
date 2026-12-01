<?php

namespace App\Jobs;

use RuntimeException;
use Stancl\Tenancy\Contracts\TenantWithDatabase;
use Stancl\Tenancy\Events\DatabaseDeleted;
use Stancl\Tenancy\Events\DeletingDatabase;

/**
 * Drops the tenant database when the tenant row is deleted.
 * The pipeline calls handle() directly, so this stays synchronous.
 * A database that was never created is left alone.
 */
class DeleteTenantDatabase
{
    public function __construct(protected TenantWithDatabase $tenant) {}

    public function handle(): void
    {
        $prefix = (string) config('tenancy.database.prefix');
        $database = $this->tenant->database()->getName();

        if (! str_starts_with($prefix, 'wl_') || ! str_starts_with($database, $prefix)) {
            throw new RuntimeException("Refusing to drop database [{$database}].");
        }

        $manager = $this->tenant->database()->manager();

        if (! $manager->databaseExists($database)) {
            return;
        }

        event(new DeletingDatabase($this->tenant));

        $manager->deleteDatabase($this->tenant);

        event(new DatabaseDeleted($this->tenant));
    }
}
