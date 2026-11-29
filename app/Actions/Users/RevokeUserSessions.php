<?php

namespace App\Actions\Users;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class RevokeUserSessions
{
    /**
     * Sessions are rows in the tenant database. The database driver starts
     * the session only after tenancy is initialized, so this deletes logins
     * for this tenant and leaves every other tenant, and the central app, alone.
     * The browser still sends the old cookie. It no longer matches a row,
     * so the next request is a guest.
     * Pass the current session id to keep that login and drop the others.
     */
    public function __invoke(User $user, ?string $keepSessionId = null): void
    {
        $sessions = DB::table('sessions')->where('user_id', $user->id);

        if ($keepSessionId !== null) {
            $sessions->where('id', '!=', $keepSessionId);
        }

        $sessions->delete();
    }
}
