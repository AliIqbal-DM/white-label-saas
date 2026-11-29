<?php

namespace App\Http\Controllers\Tenant;

use App\Events\ImpersonationEnded;
use App\Events\ImpersonationStarted;
use App\Http\Controllers\Controller;
use App\Models\CentralAdmin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Stancl\Tenancy\Database\Models\ImpersonationToken;
use Stancl\Tenancy\Features\UserImpersonation;
use Symfony\Component\HttpFoundation\Response;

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
        if (is_array($request->session()->get('impersonation'))) {
            return response('Stop the current impersonation first.', 403);
        }

        $impersonationToken = ImpersonationToken::query()->find($token);

        if ($impersonationToken === null) {
            abort(404);
        }

        $impersonatorId = $impersonationToken->impersonator_id;
        $impersonatorType = (string) $impersonationToken->impersonator_type;
        $targetUserId = (string) $impersonationToken->user_id;
        $impersonatorName = CentralAdmin::query()->find($impersonatorId)?->name;

        $response = UserImpersonation::makeResponse($impersonationToken);

        $startedAt = now()->toIso8601String();

        $request->session()->put('impersonation', [
            'impersonator_type' => $impersonatorType,
            'impersonator_id' => $impersonatorId === null ? null : (int) $impersonatorId,
            'impersonator_name' => $impersonatorName,
            'target_user_id' => $targetUserId,
            'context' => 'central',
            'started_at' => $startedAt,
        ]);

        event(new ImpersonationStarted(
            tenantId: (string) tenant()->getTenantKey(),
            targetUserId: $targetUserId,
            impersonatorType: $impersonatorType,
            impersonatorId: (int) $impersonatorId,
            context: 'central',
            startedAt: $startedAt,
        ));

        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }

    /**
     * Outside the suspension check, so a tenant suspended after the
     * impersonation started can still be left.
     */
    public function stop(Request $request): RedirectResponse
    {
        $impersonation = $request->session()->get('impersonation');

        if (! is_array($impersonation)) {
            return redirect()->route('tenant.dashboard');
        }

        $this->stopImpersonating();

        $request->session()->forget('impersonation');

        $endedAt = now()->toIso8601String();

        event(new ImpersonationEnded(
            tenantId: (string) tenant()->getTenantKey(),
            targetUserId: (string) ($impersonation['target_user_id'] ?? ''),
            impersonatorType: (string) ($impersonation['impersonator_type'] ?? ''),
            impersonatorId: (int) ($impersonation['impersonator_id'] ?? 0),
            context: (string) ($impersonation['context'] ?? 'central'),
            startedAt: (string) ($impersonation['started_at'] ?? $endedAt),
            endedAt: $endedAt,
        ));

        return redirect()->away(central_url('/tenants/'.tenant()->getTenantKey()));
    }

    /**
     * v3.10 UserImpersonation has no stopImpersonating(). On 4.x that method
     * logs out the guard stored in the session. This flow always logged in
     * the tenant guard, so that is the guard logged out.
     */
    private function stopImpersonating(): void
    {
        Auth::guard('tenant')->logout();
    }
}
