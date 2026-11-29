<?php

namespace App\Actions\Users;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateOwnProfile
{
    use ChecksCurrentPassword;

    /**
     * Email and password stay in separate actions so a later change can
     * block one of them while a user is being impersonated.
     * This action never changes the role.
     */
    public function __invoke(User $user, string $name, string $email, string $currentPassword): User
    {
        $this->assertCurrentPassword($user, $currentPassword);

        $name = trim($name);
        $email = User::normalizeEmail($email);

        return DB::transaction(function () use ($user, $name, $email) {
            $this->assertEmailAvailable($email, $user);

            $user->name = $name;
            $user->email = $email;
            $user->save();

            return $user->refresh();
        });
    }

    private function assertEmailAvailable(string $email, User $user): void
    {
        $taken = User::query()
            ->where('email', $email)
            ->whereKeyNot($user->id)
            ->exists();

        if ($taken) {
            throw ValidationException::withMessages([
                'email' => __('validation.unique', ['attribute' => 'email']),
            ]);
        }
    }
}
