<?php

namespace App\Http\Requests\Tenant;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class UpdateUserRequest extends FormRequest
{
    use NormalizesUserEmail;

    public function authorize(): bool
    {
        $user = $this->route('user');

        return $user instanceof User
            && ($this->user('tenant')?->can('update', $user) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $user = $this->route('user');

        return [
            'name' => UserRequestRules::name(),
            'email' => UserRequestRules::email($user instanceof User ? $user : null),
            'role' => UserRequestRules::role(),
        ];
    }
}
