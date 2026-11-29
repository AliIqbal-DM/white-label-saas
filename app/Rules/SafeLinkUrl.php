<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A tenant link may be http, https, mailto, or a same-site path.
 * Checked after trimming, and the scheme comparison is case-insensitive.
 * javascript:, data:, vbscript:, and protocol-relative URLs are rejected,
 * including a scheme that hides a control character or a space.
 */
class SafeLinkUrl implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::allows($value)) {
            $fail('The :attribute must be an http, https, mailto, or site link.');
        }
    }

    public static function allows(string $value): bool
    {
        $url = trim($value);

        if ($url === '' || preg_match('/[\x00-\x1F\x7F]/', $url) === 1) {
            return false;
        }

        if (str_starts_with($url, '//')) {
            return false;
        }

        if (str_starts_with($url, '/')) {
            return true;
        }

        $colon = strpos($url, ':');

        if ($colon === false) {
            return false;
        }

        $scheme = substr($url, 0, $colon);

        if (preg_match('/\s/', $scheme) === 1 || preg_match('/^[a-z][a-z0-9+.-]*$/i', $scheme) !== 1) {
            return false;
        }

        $scheme = strtolower($scheme);

        if ($scheme === 'mailto') {
            return true;
        }

        return in_array($scheme, ['http', 'https'], true)
            && str_starts_with(strtolower($url), $scheme.'://');
    }
}
