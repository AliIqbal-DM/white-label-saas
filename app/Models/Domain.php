<?php

namespace App\Models;

use Stancl\Tenancy\Database\Models\Domain as BaseDomain;

/**
 * @property bool $is_primary
 */
class Domain extends BaseDomain
{
    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
        ];
    }

    /**
     * A platform subdomain is a host under the central domain, such as
     * acme.platform.test. A custom domain does not end with that suffix.
     */
    public function isSubdomain(): bool
    {
        $domain = strtolower($this->domain);

        foreach (config('tenancy.central_domains') as $central) {
            $central = strtolower((string) $central);

            if ($central !== '' && str_ends_with($domain, '.'.$central)) {
                return true;
            }
        }

        return false;
    }
}
