<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The domain rows for one tenant: no repeated hostname, and exactly one primary.
 */
class TenantDomainList implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_array($value)) {
            return;
        }

        $hostnames = collect($value)->map(function ($row) {
            if (! is_array($row)) {
                return '';
            }

            return ValidTenantDomain::normalize((string) ($row['domain'] ?? ''));
        })->filter();

        if ($hostnames->duplicates()->isNotEmpty()) {
            $fail('Each domain can only be added once.');
        }

        $primary = collect($value)->filter(function ($row) {
            return is_array($row) && filter_var($row['is_primary'] ?? false, FILTER_VALIDATE_BOOLEAN);
        })->count();

        if ($primary !== 1) {
            $fail('A tenant needs exactly one primary domain.');
        }
    }
}
