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
            $this->guardLastAdmin($locked, $adminCount, $role !== TenantRole::Admin);
            $this->assertEmailAvailable($email, $locked);

            $locked->name = $name;
            $locked->email = $email;
            $locked->role = $role;
            $locked->save();

            return $locked;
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
