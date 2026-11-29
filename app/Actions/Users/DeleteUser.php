<?php

namespace App\Actions\Users;

use App\Models\User;

class DeleteUser
{
    use LocksTenantAdmins;

    public function __invoke(User $user): void
    {
        $this->withLockedAdmins($user, function (User $locked, int $adminCount) {
            $this->guardLastAdmin($locked, $adminCount, true);

            app(RevokeUserSessions::class)($locked);

            $locked->delete();
        });
    }
}
