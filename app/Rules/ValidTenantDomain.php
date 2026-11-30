<?php

namespace App\Rules;

use App\Support\ReservedNames;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A tenant domain is a hostname. Platform subdomains are one or more labels
 * under the central domain. Anything else is a custom domain, and a custom
 * domain cannot be the central domain or sit underneath it.
 */
class ValidTenantDomain implements ValidationRule
{
    /**
     * Alias of the shared list. Callers that already read this constant
     * keep working, and a tenant id uses the same words.
     *
     * @var list<string>
     */
    public const RESERVED_LABELS = ReservedNames::LIST;

    public static function normalize(string $value): string
    {
        return strtolower(trim($value));
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail('The :attribute must be a hostname.');

            return;
        }

        $domain = self::normalize($value);

        if ($domain === '' || preg_match('/[\s\/:]/', $domain) === 1) {
            $fail('The :attribute must be a hostname, without a protocol, path, or port.');

            return;
        }

        if (! self::isHostname($domain)) {
            $fail('The :attribute must be a valid hostname.');

            return;
        }

        $central = self::centralDomainOf($domain);

        if ($central === null) {
            return;
        }

        if ($domain === $central) {
            $fail('The :attribute cannot be the central domain.');

            return;
        }

        $prefix = substr($domain, 0, -strlen('.'.$central));

        foreach (explode('.', $prefix) as $label) {
            if (in_array($label, self::RESERVED_LABELS, true)) {
                $fail('The :attribute is reserved.');

                return;
            }
        }
    }

    public static function isHostname(string $domain): bool
    {
        if (strlen($domain) > 253) {
            return false;
        }

        foreach (explode('.', $domain) as $label) {
            if (strlen($label) > 63 || preg_match('/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?$/', $label) !== 1) {
                return false;
            }
        }

        return true;
    }

    /**
     * The central domain this host belongs to, when the host is that domain
     * or a subdomain of it. Compared on a label boundary, so myplatform.test
     * is not treated as a subdomain of platform.test.
     */
    public static function centralDomainOf(string $domain): ?string
    {
        foreach (config('tenancy.central_domains') as $central) {
            $central = strtolower((string) $central);

            if ($central === '') {
                continue;
            }

            if ($domain === $central || str_ends_with($domain, '.'.$central)) {
                return $central;
            }
        }

        return null;
    }
}
