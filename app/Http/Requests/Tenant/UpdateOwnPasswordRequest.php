<?php

namespace App\Http\Requests\Tenant;

use Illuminate\Foundation\Http\FormRequest;

class UpdateOwnPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('tenant') !== null;
    }

    /**
     * Role is rejected. Password and profile stay separate so a later
     * impersonation guard can block one without the other.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'current_password' => UserRequestRules::currentPassword(),
            'password' => UserRequestRules::password(),
            'role' => ['prohibited'],
        ];
    }
}
