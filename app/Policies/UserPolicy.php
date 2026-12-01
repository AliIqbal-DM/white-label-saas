<?php

namespace App\Policies;

use App\Models\User;
use App\Support\Impersonation;

/**
 * A tenant admin manages the tenant's users.
 * A tenant user does not, including their own account: that goes through
 * the own-account actions, which are not these abilities.
 */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, User $target): bool
    {
        return $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, User $target): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, User $target): bool
    {
        if ($user->is($target) || $target->isOwner()) {
            return false;
        }

        return $user->isAdmin();
    }

    /**
     * Own password changes go through the account page, which asks for
     * the current password. This ability is only for someone else's account.
     * The owner's password is never reset from here. They change it on
     * their account page, or a super admin uses the central reset.
     */
    public function resetPassword(User $user, User $target): bool
    {
        if ($user->is($target) || $target->isOwner()) {
            return false;
        }

        return $user->isAdmin();
    }

    /**
     * A tenant admin may impersonate someone they strictly outrank, so an
     * admin can sign in as a user and never as another admin. The owner
     * is an admin, so this already refuses them. A user outranks nobody.
     * The actor cannot impersonate themselves, and a session that is
     * already impersonating cannot start another one.
     */
    public function impersonate(User $actor, User $target): bool
    {
        if (Impersonation::active()) {
            return false;
        }

        if ($actor->is($target)) {
            return false;
        }

        if (! $actor->isAdmin()) {
            return false;
        }

        return $actor->role->outranks($target->role);
    }
}
