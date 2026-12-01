<?php

namespace App\Actions\Impersonation;

use App\Exceptions\ImpersonationException;
use App\Models\CentralAdmin;
use App\Models\Tenant;
use App\Models\User;

class StartCentralImpersonation
{
    /**
     * Create a single-use token and return the tenant URL that redeems it.
     * The package row has no impersonator, so those columns are filled on
     * the token it just returned.
     */
    public function __invoke(CentralAdmin $admin, Tenant $tenant, string $userId): string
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

        $exists = $tenant->run(fn () => User::query()->whereKey($userId)->exists());

        if (! $exists) {
            throw new ImpersonationException('That user does not exist.');
        }

        // '/' sends the browser to the role's own dashboard. An admin
        // lands on /admin and a user lands on /app.
        $token = tenancy()->impersonate($tenant, $userId, '/', 'tenant');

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
