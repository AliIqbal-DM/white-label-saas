<?php

namespace App\Http\Controllers\Central;

use App\Actions\Audit\RecordAuditEvent;
use App\Http\Controllers\Controller;
use App\Models\CentralAdmin;
use App\Models\Tenant;
use App\Models\TenantAdminCredential;
use Illuminate\Http\JsonResponse;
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
}
