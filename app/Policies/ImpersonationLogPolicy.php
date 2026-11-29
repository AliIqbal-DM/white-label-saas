<?php

namespace App\Policies;

use App\Enums\CentralRole;
use App\Models\CentralAdmin;

/**
 * The audit log is super-admin only. Support may impersonate a tenant
 * user, and that still writes a row, but support cannot read the log.
 */
class ImpersonationLogPolicy
{
    public function viewAny(CentralAdmin $admin): bool
    {
        return $admin->role === CentralRole::SuperAdmin;
    }
}
