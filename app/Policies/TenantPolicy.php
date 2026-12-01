<?php

namespace App\Policies;

use App\Enums\CentralRole;
use App\Models\CentralAdmin;
use App\Models\Tenant;

/**
 * Central admins are the only users who can reach these abilities.
 * The CentralAdmin type hint is what keeps a tenant user out.
 */
class TenantPolicy
{
    public function viewAny(CentralAdmin $admin): bool
    {
        return $this->isCentralStaff($admin);
    }

    public function view(CentralAdmin $admin, Tenant $tenant): bool
    {
        return $this->isCentralStaff($admin);
    }

    public function impersonate(CentralAdmin $admin, Tenant $tenant): bool
    {
        return $this->isCentralStaff($admin);
    }

    public function create(CentralAdmin $admin): bool
    {
        return $this->isSuperAdmin($admin);
    }

    public function update(CentralAdmin $admin, Tenant $tenant): bool
    {
        return $this->isSuperAdmin($admin);
    }

    public function suspend(CentralAdmin $admin, Tenant $tenant): bool
    {
        return $this->isSuperAdmin($admin) && $tenant->isActive();
    }

    public function reactivate(CentralAdmin $admin, Tenant $tenant): bool
    {
        return $this->isSuperAdmin($admin) && $tenant->isSuspended();
    }

    public function retryProvisioning(CentralAdmin $admin, Tenant $tenant): bool
    {
        return $this->isSuperAdmin($admin) && $tenant->isFailed();
    }

    public function delete(CentralAdmin $admin, Tenant $tenant): bool
    {
        return $this->isSuperAdmin($admin);
    }

    public function manageDomains(CentralAdmin $admin, Tenant $tenant): bool
    {
        return $this->isSuperAdmin($admin);
    }

    private function isCentralStaff(CentralAdmin $admin): bool
    {
        return in_array($admin->role, [CentralRole::SuperAdmin, CentralRole::Support], true);
    }

    private function isSuperAdmin(CentralAdmin $admin): bool
    {
        return $admin->role === CentralRole::SuperAdmin;
    }
}
