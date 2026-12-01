<?php

namespace App\Actions\Impersonation;

use App\Enums\ImpersonationContext;
use App\Enums\ImpersonatorType;
use App\Events\ImpersonationStarted;
use App\Models\User;
use App\Support\Impersonation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Throwable;

/**
 * A tenant admin signs in as one of their own users.
 * The session id changes because loginUsingId regenerates it.
 */
class StartTenantImpersonation
{
    public function __invoke(User $admin, User $target): RedirectResponse
    {
        if (! $admin->can('impersonate', $target)) {
            abort(403);
        }

        $startedAt = now()->toIso8601String();

        Impersonation::remember([
            'impersonator_type' => ImpersonatorType::TenantUser->value,
            'impersonator_id' => (int) $admin->getKey(),
            'impersonator_name' => $admin->name,
            'impersonator_email' => $admin->email,
            'target_user_id' => (string) $target->getKey(),
            'context' => ImpersonationContext::Tenant->value,
            'return_url' => route('tenant.admin.users.index'),
            'started_at' => $startedAt,
        ]);

        $loggedIn = Auth::guard('tenant')->loginUsingId($target->getKey());

        if ($loggedIn === false) {
            Impersonation::forget();
            abort(404);
        }

        try {
            event(new ImpersonationStarted(
                tenantId: (string) tenant()->getTenantKey(),
                targetUserId: (string) $target->getKey(),
                impersonatorType: ImpersonatorType::TenantUser->value,
                impersonatorId: (int) $admin->getKey(),
                context: ImpersonationContext::Tenant->value,
                startedAt: $startedAt,
            ));
        } catch (Throwable $exception) {
            report($exception);

            // An impersonation with no audit row cannot be traced afterwards.
            // The target is already signed in, so continuing would let someone
            // act as that user with no record.
            Auth::guard('tenant')->logout();
            Impersonation::forget();

            return redirect()
                ->route('tenant.login')
                ->with('error', 'The impersonation could not be recorded, so it was cancelled.');
        }

        return redirect()->route('tenant.app.dashboard');
    }
}
