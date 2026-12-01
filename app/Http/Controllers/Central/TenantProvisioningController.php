<?php

namespace App\Http\Controllers\Central;

use App\Enums\TenantStatus;
use App\Http\Controllers\Controller;
use App\Jobs\ProvisionTenantJob;
use App\Models\Tenant;
use Illuminate\Http\RedirectResponse;

class TenantProvisioningController extends Controller
{
    public function retry(Tenant $tenant): RedirectResponse
    {
        $this->authorize('retryProvisioning', $tenant);

        $tenant->update([
            'status' => TenantStatus::Provisioning,
            'provisioning_error' => null,
        ]);

        ProvisionTenantJob::dispatch($tenant->getTenantKey())->afterCommit();

        return back()->with('success', 'Provisioning restarted.');
    }
}
