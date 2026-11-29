<?php

namespace App\Actions\Impersonation;

use App\Enums\ImpersonationEndReason;
use App\Events\ImpersonationEnded;
use App\Support\Impersonation;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Stop and Log out share this while an impersonation is active.
 * The tenant guard is logged out, the session record is cleared,
 * and the browser returns to the central tenant page.
 */
class EndImpersonation
{
    public function __invoke(ImpersonationEndReason $reason): Response
    {
        $current = Impersonation::current() ?? [];
        $endedAt = now()->toIso8601String();

        // The end listener reads the audit id from the session record.
        // Forget runs after the event so that id is still there.
        event(new ImpersonationEnded(
            tenantId: (string) tenant()->getTenantKey(),
            targetUserId: (string) ($current['target_user_id'] ?? ''),
            impersonatorType: (string) ($current['impersonator_type'] ?? ''),
            impersonatorId: (int) ($current['impersonator_id'] ?? 0),
            context: (string) ($current['context'] ?? 'central'),
            startedAt: (string) ($current['started_at'] ?? $endedAt),
            endedAt: $endedAt,
            reason: $reason,
        ));

        // v3.10 UserImpersonation has no stopImpersonating(). On 4.x that
        // method logs out the guard stored in the session. This flow always
        // logged in the tenant guard, so that is the guard logged out.
        Auth::guard('tenant')->logout();
        Impersonation::forget();

        // The browser is on the tenant host. A normal redirect is followed
        // inside Inertia's request and never reaches the central domain.
        // Inertia::location sends the browser there as a full page visit.
        // A non-Inertia post still receives a redirect to the same URL.
        return Inertia::location(central_url('/tenants/'.tenant()->getTenantKey()));
    }
}
