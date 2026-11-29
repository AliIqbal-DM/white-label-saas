<?php

namespace App\Http\Requests\Tenant;

use App\Enums\TenantRole;
use App\Models\User;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Shared field rules for the tenant user actions.
 * Each form request picks the fields that action accepts.
 */
class UserRequestRules
{
    /**
     * @return array<int, mixed>
     */
    public static function name(): array
    {
        return ['bail', 'required', 'string', 'max:255'];
    }

    /**
     * @return array<int, mixed>
     */
    public static function email(?User $ignore = null): array
    {
        $unique = Rule::unique(User::class, 'email');

        if ($ignore !== null) {
            $unique->ignore($ignore);
        }

        return ['bail', 'required', 'string', 'email', 'max:255', $unique];
    }

    /**
     * @return array<int, mixed>
     */
    public static function role(): array
    {
        return ['bail', 'required', Rule::enum(TenantRole::class)];
    }

    /**
     * @return array<int, mixed>
     */
    public static function password(): array
    {
        return ['bail', 'required', 'string', 'confirmed', Password::defaults()];
    }

    /**
     * @return array<int, mixed>
     */
    public static function currentPassword(): array
    {
        return ['bail', 'required', 'string', 'current_password:tenant'];
    }
}
