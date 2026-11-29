<?php

namespace App\Http\Controllers\Central;

use App\Actions\Tenants\ReactivateTenant;
use App\Actions\Tenants\SuspendTenant;
use App\Http\Controllers\Controller;
use App\Models\Tenant;
use Illuminate\Http\RedirectResponse;

class TenantStatusController extends Controller
{
    public function suspend(Tenant $tenant, SuspendTenant $suspendTenant): RedirectResponse
    {
        $this->authorize('suspend', $tenant);

        $suspendTenant($tenant);

        return redirect()
            ->route('central.tenants.show', $tenant)
            ->with('success', 'Tenant suspended.');
    }

    public function reactivate(Tenant $tenant, ReactivateTenant $reactivateTenant): RedirectResponse
    {
        $this->authorize('reactivate', $tenant);

        $reactivateTenant($tenant);

        return redirect()
            ->route('central.tenants.show', $tenant)
            ->with('success', 'Tenant reactivated.');
    }
}
