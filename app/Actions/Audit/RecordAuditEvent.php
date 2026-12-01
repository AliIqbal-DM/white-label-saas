<?php

namespace App\Actions\Audit;

use App\Models\AuditEvent;
use App\Models\CentralAdmin;
use App\Models\Tenant;
use Illuminate\Http\Request;

/**
 * Write one audit row. Callers record the event before they return a
 * password. If this insert throws, that password is not returned.
 */
class RecordAuditEvent
{
    public function __invoke(
        string $action,
        CentralAdmin $actor,
        Tenant $tenant,
        ?string $subject,
        Request $request,
    ): AuditEvent {
        return AuditEvent::query()->create([
            'action' => $action,
            'actor_type' => 'central_admin',
            'actor_id' => (string) $actor->getKey(),
            'actor_name' => $actor->name,
            'actor_email' => $actor->email,
            'tenant_id' => (string) $tenant->getTenantKey(),
            'tenant_name' => $tenant->name,
            'subject' => $subject,
            'ip_address' => $request->ip(),
            'user_agent' => $this->userAgent($request),
        ]);
    }

    private function userAgent(Request $request): ?string
    {
        $agent = $request->userAgent();

        if (! is_string($agent) || $agent === '') {
            return null;
        }

        return mb_substr($agent, 0, 255);
    }
}
