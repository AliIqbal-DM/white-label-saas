<?php

namespace App\Actions\Users;

use App\Enums\TenantRole;
use App\Exceptions\LastAdminException;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Lock the admin rows, then the user being changed.
 * Two admins acting together both wait on those rows, so one of them
 * sees the result of the other before the tenant can lose its last admin.
 */
trait LocksTenantAdmins
{
    /**
     * @template T
     *
     * @param  callable(User, int): T  $callback
     * @return T
     */
    protected function withLockedAdmins(User $user, callable $callback): mixed
    {
        return DB::transaction(function () use ($user, $callback) {
            // Lock every admin row in the same order. The second admin
            // waits until the first commits, then sees who is left.
            $adminCount = User::query()
                ->where('role', TenantRole::Admin->value)
                ->orderBy('id')
                ->lockForUpdate()
                ->pluck('id')
                ->count();

            $locked = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            return $callback($locked, $adminCount);
        });
    }

    protected function guardLastAdmin(User $user, int $adminCount, bool $removesAdmin): void
    {
        if ($user->isAdmin() && $removesAdmin && $adminCount <= 1) {
            throw new LastAdminException;
        }
    }
}
