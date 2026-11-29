<?php

namespace App\Actions\Tenants;

use App\Enums\TenantStatus;
use App\Models\Tenant;

class SuspendTenant
{
    public function __invoke(Tenant $tenant): Tenant
    {
        $tenant->update([
            'status' => TenantStatus::Suspended,
            'suspended_at' => now(),
        ]);

        return $tenant->refresh();
    }
}
