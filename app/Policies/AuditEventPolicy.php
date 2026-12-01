<?php

namespace App\Policies;

use App\Enums\CentralRole;
use App\Models\CentralAdmin;

/**
 * Credential access is super-admin only. Support cannot read who revealed
 * or reset a first-admin password.
 */
class AuditEventPolicy
{
    public function viewAny(CentralAdmin $admin): bool
    {
        return $admin->role === CentralRole::SuperAdmin;
    }
}
