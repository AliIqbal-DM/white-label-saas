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
 * Stop ends the top hop and leaves whatever is underneath.
 * Log out and expiry end every hop, newest first, then leave the tenant.
 */
class EndImpersonation
{
    public const UNAVAILABLE_ADMIN = 'The admin who started this impersonation is no longer available, so you were signed out.';

    public function __invoke(ImpersonationEndReason $reason): Response
    {
        if (! Impersonation::active()) {
            return redirect('/');
        }

        if ($reason === ImpersonationEndReason::Stopped) {
            return $this->stopOne();
        }

        return $this->endChain($reason);
    }

    private function stopOne(): Response
    {
        $frame = Impersonation::top() ?? [];
        $endedAt = now()->toIso8601String();
        $context = (string) ($frame['context'] ?? ImpersonationContext::Central->value);

        // The end listener reads the audit id from the top frame.
        // Pop runs after the event so that id is still there.
        $this->fireEnded($frame, $endedAt, ImpersonationEndReason::Stopped);

        // Pop before loginUsingId. The ended frame must not be copied
        // onto the new session id. A frame underneath is, and the banner
        // keeps showing it.
        Impersonation::pop();

        if ($context === ImpersonationContext::Tenant->value) {
            if ($this->restoreAdmin($frame)) {
                return redirect()->to($this->returnUrl($frame));
            }

            $this->endRemaining(ImpersonationEndReason::Stopped);

            return $this->signOut(self::UNAVAILABLE_ADMIN);
        }

        // v3.10 UserImpersonation has no stopImpersonating(). On 4.x that
        // method logs out the guard stored in the session. This flow always
        // logged in the tenant guard, so that is the guard logged out.
        Auth::guard('tenant')->logout();
        Impersonation::clear();

        // The browser is on the tenant host. A normal redirect is followed
        // inside Inertia's request and never reaches the central domain.
        // Inertia::location sends the browser there as a full page visit.
        return Inertia::location($this->centralReturn());
    }

    private function endChain(ImpersonationEndReason $reason): Response
    {
        $root = Impersonation::root() ?? [];

        $this->endRemaining($reason);

        if ($reason === ImpersonationEndReason::LoggedOut) {
            return $this->signOut();
        }

        // Expiry keeps the destination a single hop already used.
        // A chain that started in the tenant restores that admin.
        // A chain that started from central returns to the tenant page.
        $context = (string) ($root['context'] ?? ImpersonationContext::Central->value);

        if ($context === ImpersonationContext::Tenant->value) {
            if ($this->restoreAdmin($root)) {
                return redirect()->to($this->returnUrl($root));
            }

            return $this->signOut(self::UNAVAILABLE_ADMIN);
        }

        Auth::guard('tenant')->logout();

        return Inertia::location($this->centralReturn());
    }

    private function endRemaining(ImpersonationEndReason $reason): void
    {
        $endedAt = now()->toIso8601String();

        while (($frame = Impersonation::top()) !== null) {
            $this->fireEnded($frame, $endedAt, $reason);
            Impersonation::pop();
        }

        Impersonation::clear();
    }

    /**
     * @param  array<string, mixed>  $frame
     */
    private function fireEnded(array $frame, string $endedAt, ImpersonationEndReason $reason): void
    {
        event(new ImpersonationEnded(
            tenantId: (string) tenant()->getTenantKey(),
            targetUserId: (string) ($frame['target_user_id'] ?? ''),
            impersonatorType: (string) ($frame['impersonator_type'] ?? ''),
            impersonatorId: (int) ($frame['impersonator_id'] ?? 0),
            context: (string) ($frame['context'] ?? ImpersonationContext::Central->value),
            startedAt: (string) ($frame['started_at'] ?? $endedAt),
            endedAt: $endedAt,
            reason: $reason,
        ));
    }

    /**
     * @param  array<string, mixed>  $frame
     */
    private function restoreAdmin(array $frame): bool
    {
        $id = $frame['impersonator_id'] ?? null;

        if (! is_int($id) && ! (is_string($id) && ctype_digit($id))) {
            return false;
        }

        $admin = User::query()->find($id);

        if (! $admin instanceof User || ! $admin->isAdmin()) {
            return false;
        }

        // loginUsingId regenerates the session id, so the impersonated
        // user's session is not reused. The stack already has this frame
        // removed, and anything underneath travels with the new id.
        return Auth::guard('tenant')->loginUsingId($admin->getKey()) !== false;
    }

    /**
     * @param  array<string, mixed>  $frame
     */
    private function returnUrl(array $frame): string
    {
        $returnUrl = $frame['return_url'] ?? null;

        if (is_string($returnUrl) && $returnUrl !== '') {
            return $returnUrl;
        }

        return route('tenant.admin.users.index');
    }

    private function centralReturn(): string
    {
        return central_url('/tenants/'.tenant()->getTenantKey());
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
