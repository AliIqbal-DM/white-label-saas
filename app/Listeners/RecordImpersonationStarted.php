<?php

namespace App\Listeners;

use App\Events\ImpersonationStarted;
use App\Models\ImpersonationLog;
use App\Models\User;
use App\Support\Impersonation;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

/**
 * Writes the audit row on the central connection while the tenant request
 * is still initialized. The signed-in user is the target. The impersonator's
 * name and email were copied onto the session before this event.
 */
class RecordImpersonationStarted
{
    public function handle(ImpersonationStarted $event): void
    {
        $current = Impersonation::current() ?? [];
        $user = Auth::guard('tenant')->user();

        if (! $user instanceof User) {
            throw new RuntimeException('The impersonated user is not signed in.');
        }

        $name = $current['impersonator_name'] ?? null;
        $email = $current['impersonator_email'] ?? null;

        if (! is_string($name) || $name === '' || ! is_string($email) || $email === '') {
            throw new RuntimeException('The impersonator snapshot is missing.');
        }

        $role = $user->role;
        $tenant = tenant();

        $log = ImpersonationLog::query()->create([
            'tenant_id' => $event->tenantId,
            'tenant_name' => (string) $tenant->name,
            'context' => $event->context,
            'impersonator_type' => $event->impersonatorType,
            'impersonator_id' => $event->impersonatorId,
            'impersonator_name' => $name,
            'impersonator_email' => $email,
            'target_user_id' => (string) $user->getKey(),
            'target_name' => (string) $user->name,
            'target_email' => (string) $user->email,
            'target_role' => $role instanceof \BackedEnum ? $role->value : (string) $role,
            'started_at' => $event->startedAt,
            'ip_address' => request()->ip(),
            'user_agent' => $this->userAgent(),
        ]);

        Impersonation::attachAuditLog((int) $log->getKey());
    }

    /**
     * The column is 255 characters. A longer agent must not fail the insert,
     * because a failed insert cancels the impersonation.
     */
    private function userAgent(): ?string
    {
        $agent = request()->userAgent();

        if (! is_string($agent) || $agent === '') {
            return null;
        }

        return mb_substr($agent, 0, 255);
    }
}
