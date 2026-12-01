<?php

namespace App\Http\Controllers\Central;

use App\Actions\Audit\RecordAuditEvent;
use App\Actions\Tenants\ResetTenantAdminPassword;
use App\Http\Controllers\Controller;
use App\Models\CentralAdmin;
use App\Models\Tenant;
use App\Models\TenantAdminCredential;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class TenantCredentialController extends Controller
{
    /**
     * The password is returned once, in this JSON body, and nowhere else.
     * The audit row is written first. If that insert fails, this does not
     * return the password.
     */
    public function reveal(Request $request, Tenant $tenant, RecordAuditEvent $record): JsonResponse
    {
        $this->authorize('revealCredentials', $tenant);

        $actor = $request->user('central');
        $credential = $tenant->adminCredential;

        if (! $actor instanceof CentralAdmin || ! $credential instanceof TenantAdminCredential || ! $credential->isReadable()) {
            abort(403);
        }

        $record(
            'credentials.revealed',
            $actor,
            $tenant,
            $credential->email,
            $request,
        );

        return response()->json([
            'password' => $credential->password,
        ], 200, [
            'Cache-Control' => 'no-store',
        ]);
    }

    /**
     * The new password is not in the redirect. The audit row is written
     * first, so a failed insert does not change the owner's password.
     */
    public function reset(Request $request, Tenant $tenant, ResetTenantAdminPassword $reset, RecordAuditEvent $record): RedirectResponse
    {
        $this->authorize('resetCredentials', $tenant);

        $actor = $request->user('central');

        if (! $actor instanceof CentralAdmin) {
            abort(403);
        }

        $email = $tenant->run(function () {
            return User::query()->where('is_owner', true)->value('email');
        });

        $record(
            'credentials.reset',
            $actor,
            $tenant,
            is_string($email) ? $email : null,
            $request,
        );

        $reset($tenant);

        return redirect()
            ->route('central.tenants.show', $tenant)
            ->with('success', 'A new password was generated. Reveal it to share with the admin.');
    }
}
