<?php

namespace App\Actions\Tenants;

use App\Actions\Users\SetUserPassword;
use App\Models\Tenant;
use App\Models\TenantAdminCredential;
use App\Models\User;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Replace the owner's password and store a new encrypted copy.
 * The plain password is not returned. SetUserPassword revokes the
 * owner's sessions, so the previous password stops working immediately.
 */
class ResetTenantAdminPassword
{
    public function __invoke(Tenant $tenant): void
    {
        $password = Str::password(20);

        $owner = $tenant->run(function () use ($password) {
            $owner = User::query()->where('is_owner', true)->first();

            if (! $owner instanceof User) {
                throw new RuntimeException('This tenant has no owner.');
            }

            return app(SetUserPassword::class)($owner, $password);
        });

        // Central connection, so this is not inside the tenant transaction
        // that set the password. The encrypted cast is what stores it.
        TenantAdminCredential::query()->updateOrCreate(
            ['tenant_id' => $tenant->getTenantKey()],
            [
                'user_id' => (string) $owner->getKey(),
                'email' => $owner->email,
                'password' => $password,
            ],
        );
    }
}
