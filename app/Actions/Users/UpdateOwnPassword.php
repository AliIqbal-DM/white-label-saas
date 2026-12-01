<?php

namespace App\Actions\Users;

use App\Models\TenantAdminCredential;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class UpdateOwnPassword
{
    use ChecksCurrentPassword;

    /**
     * Email and password stay in separate actions so a later change can
     * block one of them while a user is being impersonated.
     */
    public function __invoke(User $user, string $currentPassword, string $password, string $keepSessionId): User
    {
        $this->assertCurrentPassword($user, $currentPassword);

        $updated = DB::transaction(function () use ($user, $password, $keepSessionId) {
            $user->password = $password;
            // The current session id is kept, so this browser stays signed in.
            // Other browsers, and any remember-me cookie, do not.
            $user->remember_token = Str::random(60);
            $user->save();

            app(RevokeUserSessions::class)($user, $keepSessionId);

            return $user->refresh();
        });

        if ($updated->isOwner()) {
            $this->forgetStoredCredentials();
        }

        return $updated;
    }

    /**
     * The credential row lives on the central connection, so it cannot join
     * the tenant transaction above. It is deleted after that transaction
     * commits. The same path runs when the owner changes the password that
     * a central reset just stored. If the delete fails, the password change
     * still stands: the stored password no longer works.
     */
    private function forgetStoredCredentials(): void
    {
        if (! tenancy()->initialized) {
            return;
        }

        $tenantId = tenant()?->getTenantKey();

        if (! is_string($tenantId) || $tenantId === '') {
            return;
        }

        try {
            TenantAdminCredential::query()->where('tenant_id', $tenantId)->delete();
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
