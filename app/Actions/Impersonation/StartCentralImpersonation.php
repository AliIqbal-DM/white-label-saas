<?php

namespace App\Actions\Impersonation;

use App\Exceptions\ImpersonationException;
use App\Models\CentralAdmin;
use App\Models\Tenant;
use App\Models\User;

class StartCentralImpersonation
{
    /**
     * Create a single-use token for the tenant owner and return the URL
     * that redeems it. The package row has no impersonator, so those
     * columns are filled on the token it just returned.
     *
     * A central admin never picks a user. The only account they can open
     * is the one with is_owner set.
     */
    public function __invoke(CentralAdmin $admin, Tenant $tenant): string
    {
        if (! $admin->can('impersonate', $tenant)) {
            abort(403);
        }

        if ($tenant->isProvisioning() || $tenant->isFailed()) {
            throw new ImpersonationException('This tenant is not active yet.');
        }

        if ($tenant->isSuspended()) {
            throw new ImpersonationException('Reactivate this tenant first.');
        }

        $owner = $tenant->run(fn () => User::query()->where('is_owner', true)->first());

        if (! $owner instanceof User) {
            throw new ImpersonationException('This tenant has no owner.');
        }

        // '/' sends the browser to the role's own dashboard. The owner
        // is an admin, so they land on /admin.
        $token = tenancy()->impersonate($tenant, (string) $owner->getKey(), '/', 'tenant');

        $token->impersonator_type = 'central_admin';
        $token->impersonator_id = $admin->getKey();
        $token->save();

        return $this->url($tenant, (string) $token->getKey());
    }

    private function url(Tenant $tenant, string $token): string
    {
        $domain = $tenant->primaryDomain?->domain;

        if (! is_string($domain) || $domain === '') {
            throw new ImpersonationException('This tenant has no primary domain.');
        }

        $scheme = parse_url((string) config('app.url'), PHP_URL_SCHEME);
        $scheme = is_string($scheme) && $scheme !== '' ? $scheme : 'https';

        return $scheme.'://'.$domain.'/impersonate/'.$token;
    }
}
