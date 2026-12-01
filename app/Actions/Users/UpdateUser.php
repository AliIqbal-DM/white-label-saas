<?php

namespace App\Actions\Users;

use App\Enums\TenantRole;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class UpdateUser
{
    use LocksTenantAdmins;

    public function __invoke(User $user, string $name, string $email, TenantRole $role): User
    {
        $name = trim($name);
        $email = User::normalizeEmail($email);

        return $this->withLockedAdmins($user, function (User $locked, int $adminCount) use ($name, $email, $role) {
            $this->guardOwner($locked, $email, $role);
            $this->guardLastAdmin($locked, $adminCount, $role !== TenantRole::Admin);
            $this->assertEmailAvailable($email, $locked);

            $locked->name = $name;
            $locked->email = $email;
            $locked->role = $role;
            $locked->save();

            return $locked;
        });
    }

    /**
     * Another admin cannot change the owner's role or email, and the owner
     * cannot demote themselves. The name can still change.
     */
    private function guardOwner(User $user, string $email, TenantRole $role): void
    {
        if (! $user->isOwner()) {
            return;
        }

        $message = "The owner's role and email can't be changed.";
        $messages = [];

        if ($email !== User::normalizeEmail($user->email)) {
            $messages['email'] = $message;
        }

        if ($role !== TenantRole::Admin) {
            $messages['role'] = $message;
        }

        if ($messages !== []) {
            throw ValidationException::withMessages($messages);
        }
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
