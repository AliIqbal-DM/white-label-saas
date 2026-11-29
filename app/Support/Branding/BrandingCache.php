<?php

namespace App\Support\Branding;

use App\Models\Tenant;
use Illuminate\Contracts\Cache\Repository;

/**
 * The only reader and writer of the branding cache.
 *
 * CacheTenancyBootstrapper swaps the container's cache manager for
 * Stancl\Tenancy\CacheManager while a tenant is initialized. That subclass
 * tags every call made through CacheManager::__call — which is what the
 * Cache facade uses for get, put and forget — with "tenant" plus the tenant
 * id. A central admin saves branding with tenancy off, so a facade forget
 * would miss the tagged key a tenant request reads, and the old colours
 * would keep showing.
 *
 * store() is a real method on the manager, not __call, so the repository it
 * returns is not tagged. The tenant id is part of the key (branding:v1:{id})
 * and this object keeps that one repository for the whole process. Reads and
 * writes then hit the same untagged entry whether or not tenancy is on.
 * Capturing the repository also matters for the array store used in tests:
 * each tenancy bootstrap builds a new cache manager, and an array store only
 * remembers values held by that object.
 *
 * Forget is not wrapped in $tenant->run(). Inside the tenant the facade
 * would tag the key, and that would miss the untagged entry written here.
 * The entry expires after an hour if a forget is ever skipped. Nothing here
 * flushes the store; a shared Redis holds other applications too.
 */
class BrandingCache
{
    public const TTL_SECONDS = 3600;

    public function __construct(private Repository $store) {}

    /**
     * @return array<string, mixed>|null
     */
    public function get(Tenant $tenant): ?array
    {
        $value = $this->store->get($this->key($tenant));

        return is_array($value) ? $value : null;
    }

    /**
     * @param  array<string, mixed>  $branding
     */
    public function put(Tenant $tenant, array $branding): void
    {
        $this->store->put($this->key($tenant), $branding, self::TTL_SECONDS);
    }

    public function forget(Tenant $tenant): void
    {
        $this->store->forget($this->key($tenant));
    }

    private function key(Tenant $tenant): string
    {
        return 'branding:v1:'.$tenant->getTenantKey();
    }
}
