<?php

namespace App\Actions\Users;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class UpdateOwnPassword
{
    use ChecksCurrentPassword;

    /**
     * Email and password stay in separate actions so a later change can
     * block one of them while a user is being impersonated.
     */
    public function __invoke(User $user, string $currentPassword, string $password, string $keepSessionId): User
    {
        $this->assertCurrentPassword($user, $currentPassword);

        return DB::transaction(function () use ($user, $password, $keepSessionId) {
            $user->password = $password;
            // The current session id is kept, so this browser stays signed in.
            // Other browsers, and any remember-me cookie, do not.
            $user->remember_token = Str::random(60);
            $user->save();

            app(RevokeUserSessions::class)($user, $keepSessionId);

            return $user->refresh();
        });
    }
}
