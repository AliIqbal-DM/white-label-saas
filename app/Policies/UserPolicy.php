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
     * admin can sign in as a user and never as another admin or themselves.
     *
     * The stack decides whether a second hop is allowed:
     *
     * | Stack                                      | Result                                      |
     * |--------------------------------------------|---------------------------------------------|
     * | empty                                      | allowed (a normal tenant admin, depth 1)   |
     * | one central frame whose target is the actor | allowed (central admin acting as the owner) |
     * | one central frame for someone else        | refused                                     |
     * | one tenant frame                           | refused (already impersonating a user)     |
     * | two frames                                 | refused (the depth cap)                    |
     *
     * Outranking and "not yourself" still apply on every row. An owner
     * signed in by central therefore cannot open another admin.
     */
    public function impersonate(User $actor, User $target): bool
    {
        if ($actor->is($target) || ! $actor->isAdmin() || ! $actor->role->outranks($target->role)) {
            return false;
        }

        $frames = Impersonation::frames();

        if ($frames === []) {
            return true;
        }

        if (count($frames) !== 1) {
            return false;
        }

        $frame = $frames[0];

        return ($frame['context'] ?? null) === 'central'
            && (string) ($frame['target_user_id'] ?? '') === (string) $actor->getKey();
    }
}
