<?php

namespace App\Actions\Users;

use App\Enums\TenantRole;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateUser
{
    public function __invoke(string $name, string $email, TenantRole $role, string $password): User
    {
        $name = trim($name);
        $email = User::normalizeEmail($email);

        return DB::transaction(function () use ($name, $email, $role, $password) {
            $this->assertEmailAvailable($email);

            // Role is assigned directly. It is not mass-assignable.
            $user = new User;
            $user->name = $name;
            $user->email = $email;
            $user->password = $password;
            $user->role = $role;
            $user->save();

            return $user;
        });
    }

    private function assertEmailAvailable(string $email): void
    {
        if (User::query()->where('email', $email)->exists()) {
            throw ValidationException::withMessages([
                'email' => __('validation.unique', ['attribute' => 'email']),
            ]);
        }
    }
}
