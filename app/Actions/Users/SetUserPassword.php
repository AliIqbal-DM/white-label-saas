<?php

namespace App\Actions\Users;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SetUserPassword
{
    public function __invoke(User $user, string $password): User
    {
        return DB::transaction(function () use ($user, $password) {
            $user->password = $password;
            // A remember-me cookie would open a new session after the old
            // rows are gone. A new token makes that cookie fail.
            $user->remember_token = Str::random(60);
            $user->save();

            app(RevokeUserSessions::class)($user);

            return $user->refresh();
        });
    }
}
