<?php

namespace App\Http\Controllers\Tenant;

use App\Actions\Impersonation\EndImpersonation;
use App\Enums\ImpersonationEndReason;
use App\Events\ImpersonationStarted;
use App\Http\Controllers\Controller;
use App\Models\CentralAdmin;
use App\Support\Impersonation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Stancl\Tenancy\Database\Models\ImpersonationToken;
use Stancl\Tenancy\Features\UserImpersonation;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class ImpersonationController extends Controller
{
    /**
     * Redeem a token. The package deletes the row inside makeResponse, so
     * the impersonator is read first. A session that is already
     * impersonating returns before that, and the token stays unused.
     *
     * v3 makeResponse checks the tenant id and the 60 second ttl, logs in
     * the token's guard, deletes the row, and redirects. It stores nothing
     * about the impersonation. The session array below is ours.
     */
    public function redeem(Request $request, string $token): Response
    {
        if (Impersonation::active()) {
            return response('Stop the current impersonation first.', 403);
        }

        $impersonationToken = ImpersonationToken::query()->find($token);

        if ($impersonationToken === null) {
            abort(404);
        }

        $impersonatorId = $impersonationToken->impersonator_id;
        $impersonatorType = (string) $impersonationToken->impersonator_type;
        $targetUserId = (string) $impersonationToken->user_id;
        // Name and email are snapshotted onto the session before the audit
        // listener runs. The listener reads them from there, not from a
        // second lookup, so the row matches what this request decided.
        $impersonator = CentralAdmin::query()->find($impersonatorId);

        $response = UserImpersonation::makeResponse($impersonationToken);

        $startedAt = now()->toIso8601String();

        Impersonation::remember([
            'impersonator_type' => $impersonatorType,
            'impersonator_id' => $impersonatorId === null ? null : (int) $impersonatorId,
            'impersonator_name' => $impersonator?->name,
            'impersonator_email' => $impersonator?->email,
            'target_user_id' => $targetUserId,
            'context' => 'central',
            'started_at' => $startedAt,
        ]);

        try {
            event(new ImpersonationStarted(
                tenantId: (string) tenant()->getTenantKey(),
                targetUserId: $targetUserId,
                impersonatorType: $impersonatorType,
                impersonatorId: (int) $impersonatorId,
                context: 'central',
                startedAt: $startedAt,
            ));
        } catch (Throwable $exception) {
            report($exception);

            // An impersonation with no audit row cannot be traced afterwards.
            // The token is already spent and the tenant user is already signed
            // in, so continuing would let someone act as that user with no record.
            Auth::guard('tenant')->logout();
            Impersonation::forget();

            return redirect()
                ->route('tenant.login')
                ->with('error', 'The impersonation could not be recorded, so it was cancelled.');
        }

        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }

    /**
     * Outside the suspension check, so a tenant suspended after the
     * impersonation started can still be left.
     */
    public function stop(EndImpersonation $end): Response
    {
        if (! Impersonation::active()) {
            return redirect()->route('tenant.dashboard');
        }

        return $end(ImpersonationEndReason::Stopped);
    }
}
