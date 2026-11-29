<?php

namespace App\Http\Requests\Tenant;

use App\Models\User;

trait NormalizesUserEmail
{
    protected function prepareForValidation(): void
    {
        if ($this->exists('email')) {
            $this->merge([
                'email' => User::normalizeEmail((string) $this->input('email')),
            ]);
        }
    }
}
