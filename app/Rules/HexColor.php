<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A brand colour is exactly #RRGGBB. Callers store the normalised uppercase form.
 */
class HexColor implements ValidationRule
{
    public static function normalize(string $value): string
    {
        return strtoupper(trim($value));
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || preg_match('/^#[0-9A-F]{6}$/', self::normalize($value)) !== 1) {
            $fail('The :attribute must be a colour like #RRGGBB.');
        }
    }
}
