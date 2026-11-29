<?php

namespace App\Http\Requests\Tenant;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class UpdateOwnProfileRequest extends FormRequest
{
    use NormalizesUserEmail;

    public function authorize(): bool
    {
        return $this->user('tenant') !== null;
    }

    /**
     * Role is rejected. This endpoint changes the signed-in account only,
     * and a later impersonation guard will be able to block the email
     * without touching the role.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $user = $this->user('tenant');

        return [
            'name' => UserRequestRules::name(),
            'email' => UserRequestRules::email($user instanceof User ? $user : null),
            'current_password' => UserRequestRules::currentPassword(),
            'role' => ['prohibited'],
        ];
    }
}
