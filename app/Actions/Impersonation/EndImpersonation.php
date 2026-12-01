<?php

namespace App\Actions\Impersonation;

use App\Enums\ImpersonationContext;
use App\Enums\ImpersonationEndReason;
use App\Events\ImpersonationEnded;
use App\Models\User;
use App\Support\Impersonation;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Stop and Log out share this while an impersonation is active.
 * A central impersonation returns to the central tenant page.
 * A tenant impersonation returns to the saved users page, or signs out
 * when the original admin can no longer be restored.
 */
class EndImpersonation
{
    public const UNAVAILABLE_ADMIN = 'The admin who started this impersonation is no longer available, so you were signed out.';

    public function __invoke(ImpersonationEndReason $reason): Response
    {
        $current = Impersonation::current() ?? [];
        $endedAt = now()->toIso8601String();
        $context = (string) ($current['context'] ?? ImpersonationContext::Central->value);

        // The end listener reads the audit id from the session record.
        // Forget runs after the event so that id is still there.
        event(new ImpersonationEnded(
            tenantId: (string) tenant()->getTenantKey(),
            targetUserId: (string) ($current['target_user_id'] ?? ''),
            impersonatorType: (string) ($current['impersonator_type'] ?? ''),
            impersonatorId: (int) ($current['impersonator_id'] ?? 0),
            context: $context,
            startedAt: (string) ($current['started_at'] ?? $endedAt),
            endedAt: $endedAt,
            reason: $reason,
        ));

        if ($context === ImpersonationContext::Tenant->value) {
            return $this->endTenant($current, $reason);
        }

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

    /**
     * @param  array<string, mixed>  $current
     */
    private function endTenant(array $current, ImpersonationEndReason $reason): Response
    {
        // Drop the record before switching users, or loginUsingId copies it
        // onto the new session id and the admin is still impersonating.
        Impersonation::forget();

        if ($reason === ImpersonationEndReason::LoggedOut) {
            return $this->signOut();
        }

        if ($this->restoreAdmin($current)) {
            $returnUrl = $current['return_url'] ?? route('tenant.admin.users.index');

            return redirect()->to(is_string($returnUrl) && $returnUrl !== '' ? $returnUrl : route('tenant.admin.users.index'));
        }

        return $this->signOut(self::UNAVAILABLE_ADMIN);
    }

    /**
     * @param  array<string, mixed>  $current
     */
    private function restoreAdmin(array $current): bool
    {
        $id = $current['impersonator_id'] ?? null;

        if (! is_int($id) && ! (is_string($id) && ctype_digit($id))) {
            return false;
        }

        $admin = User::query()->find($id);

        if (! $admin instanceof User || ! $admin->isAdmin()) {
            return false;
        }

        // loginUsingId regenerates the session id, so the impersonated
        // user's session is not reused.
        return Auth::guard('tenant')->loginUsingId($admin->getKey()) !== false;
    }

    private function signOut(?string $message = null): Response
    {
        Auth::guard('tenant')->logout();
        request()->session()->invalidate();
        request()->session()->regenerateToken();

        $redirect = redirect()->route('tenant.login');

        if ($message !== null) {
            $redirect->with('error', $message);
        }

        return $redirect;
    }
}
