<?php

namespace App\Http\Requests\Tenant;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class StoreUserRequest extends FormRequest
{
    use NormalizesUserEmail;

    public function authorize(): bool
    {
        return $this->user('tenant')?->can('create', User::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => UserRequestRules::name(),
            'email' => UserRequestRules::email(),
            'role' => UserRequestRules::role(),
            'password' => UserRequestRules::password(),
        ];
    }
}
