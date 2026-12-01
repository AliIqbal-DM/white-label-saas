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
 * The new frame is pushed first, so the migrated session keeps it,
 * including a central frame that is already underneath.
 */
class StartTenantImpersonation
{
    public function __invoke(User $admin, User $target): RedirectResponse
    {
        if (! $admin->can('impersonate', $target)) {
            abort(403);
        }

        $startedAt = now()->toIso8601String();

        Impersonation::push([
            'impersonator_type' => ImpersonatorType::TenantUser->value,
            'impersonator_id' => (int) $admin->getKey(),
            'impersonator_name' => $admin->name,
            'impersonator_email' => $admin->email,
            'target_user_id' => (string) $target->getKey(),
            'target_name' => $target->name,
            'context' => ImpersonationContext::Tenant->value,
            'return_url' => route('tenant.admin.users.index'),
            'started_at' => $startedAt,
        ]);

        $loggedIn = Auth::guard('tenant')->loginUsingId($target->getKey());

        if ($loggedIn === false) {
            Impersonation::pop();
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
            // Pop this frame before switching back, or loginUsingId copies
            // it onto the admin's new session. A frame underneath stays.
            Impersonation::pop();

            if (Auth::guard('tenant')->loginUsingId($admin->getKey()) === false) {
                Auth::guard('tenant')->logout();
                Impersonation::clear();

                return redirect()
                    ->route('tenant.login')
                    ->with('error', 'The impersonation could not be recorded, so it was cancelled.');
            }

            return redirect()
                ->route('tenant.admin.users.index')
                ->with('error', 'The impersonation could not be recorded, so it was cancelled.');
        }

        return redirect()->route('tenant.app.dashboard');
    }
}
