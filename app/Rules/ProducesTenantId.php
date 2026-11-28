<?php

namespace App\Rules;

use App\Models\Tenant;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;

/**
 * The tenant id is the slug of the name. It is the database name too,
 * so it has to stay within the 50 character limit and be unused.
 */
class ProducesTenantId implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        $id = Str::slug(trim($value), '_');

        if ($id === '' || strlen($id) > 50) {
            $fail('The name must produce a tenant id of 1 to 50 characters.');

            return;
        }

        if (Tenant::query()->whereKey($id)->exists()) {
            $fail('A tenant with this name already exists.');
        }
    }
}
