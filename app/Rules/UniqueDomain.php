<?php

namespace App\Rules;

use App\Models\Domain;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Domain names are unique across every tenant. The domains.domain unique
 * index is the backstop when two requests pass this check together.
 */
class UniqueDomain implements ValidationRule
{
    public function __construct(private ?int $ignoreId = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        $domain = ValidTenantDomain::normalize($value);

        if ($domain === '') {
            return;
        }

        $query = Domain::query()->where('domain', $domain);

        if ($this->ignoreId !== null) {
            $query->whereKeyNot($this->ignoreId);
        }

        if ($query->exists()) {
            $fail('The :attribute has already been taken.');
        }
    }
}
