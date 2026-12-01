<?php

namespace App\Tenancy;

use App\Jobs\ProvisionTenantJob;
use App\Models\Tenant;
use Stancl\Tenancy\Bootstrappers\DatabaseTenancyBootstrapper as BaseDatabaseTenancyBootstrapper;
use Stancl\Tenancy\Contracts\Tenant as TenantContract;

/**
 * The package bootstrapper, when APP_ENV is local, throws
 * TenantDatabaseDoesNotExistException before a request can render.
 * A provisioning or failed tenant is answered from the central database.
 * ProvisionTenantJob sets $connecting so its own steps still connect.
 */
class DatabaseTenancyBootstrapper extends BaseDatabaseTenancyBootstrapper
{
    public function bootstrap(TenantContract $tenant): void
    {
        if ($tenant instanceof Tenant
            && ($tenant->isProvisioning() || $tenant->isFailed())
            && ! ProvisionTenantJob::$connecting) {
            return;
        }

        parent::bootstrap($tenant);
    }
}
