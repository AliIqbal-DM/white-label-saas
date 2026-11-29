<?php

namespace App\Actions\Tenants;

use App\Enums\TenantStatus;
use App\Models\Tenant;

class ReactivateTenant
{
    public function __invoke(Tenant $tenant): Tenant
    {
        $tenant->update([
            'status' => TenantStatus::Active,
            'suspended_at' => null,
        ]);

        return $tenant->refresh();
    }
}
