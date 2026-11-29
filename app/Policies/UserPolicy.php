<?php

namespace App\Policies;

use App\Models\User;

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
        if ($user->is($target)) {
            return false;
        }

        return $user->isAdmin();
    }

    /**
     * Own password changes go through the account page, which asks for
     * the current password. This ability is only for someone else's account.
     */
    public function resetPassword(User $user, User $target): bool
    {
        if ($user->is($target)) {
            return false;
        }

        return $user->isAdmin();
    }
}
