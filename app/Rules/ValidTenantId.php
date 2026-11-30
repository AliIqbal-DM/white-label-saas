<?php

namespace App\Rules;

use App\Models\Tenant;
use App\Support\ReservedNames;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The id names the database (wl_{id}), the storage folder and the cache
 * prefix, so it can never change.
 */
class ValidTenantId implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail('The :attribute must be a string.');

            return;
        }

        $id = trim($value);

        if ($id === '') {
            $fail('The :attribute is required.');

            return;
        }

        if (strlen($id) > 50) {
            $fail('The :attribute must be 50 characters or fewer.');

            return;
        }

        if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $id) !== 1) {
            $fail('The :attribute may only contain lowercase letters, numbers, and single dashes.');

            return;
        }

        if (in_array($id, ReservedNames::LIST, true)) {
            $fail('The :attribute is reserved.');

            return;
        }

        if (Tenant::query()->whereKey($id)->exists()) {
            $fail('A tenant with this ID already exists.');
        }
    }
}
