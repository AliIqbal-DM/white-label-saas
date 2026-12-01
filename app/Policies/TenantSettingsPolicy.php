<?php

namespace App\Policies;

use App\Models\User;

/**
 * The workspace page is read-only. Changing branding or domains
 * is a central action, not a tenant one.
 */
class TenantSettingsPolicy
{
    public function view(User $user): bool
    {
        return $user->isAdmin();
    }
}
