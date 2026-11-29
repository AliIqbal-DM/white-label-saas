<?php

namespace App\Actions\Users;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

trait ChecksCurrentPassword
{
    protected function assertCurrentPassword(User $user, string $currentPassword): void
    {
        if ($currentPassword === '' || ! Hash::check($currentPassword, $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => __('auth.password'),
            ]);
        }
    }
}
