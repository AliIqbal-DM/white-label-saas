<?php

namespace App\Http\Controllers\Central;

use App\Http\Controllers\Controller;
use App\Http\Requests\Central\IndexAuditEventsRequest;
use App\Models\AuditEvent;
use Carbon\CarbonInterface;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Read-only. Rows are written when a super admin reveals or resets a
 * first-admin password. There is no update or delete route: the model
 * refuses both. tenant_name is copied onto the row, so the list still
 * names a tenant after that tenant is deleted.
 */
class AuditEventController extends Controller
{
    public function index(IndexAuditEventsRequest $request): Response
    {
        $this->authorize('viewAny', AuditEvent::class);

        $events = AuditEvent::query()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (AuditEvent $event) => $this->summarize($event));

        return Inertia::render('Central/Audit/Credentials', [
            'events' => $events,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function summarize(AuditEvent $event): array
    {
        return [
            'id' => $event->id,
            'created_at' => $this->stamp($event->created_at),
            'action' => $event->action,
            'action_label' => match ($event->action) {
                'credentials.revealed' => 'Revealed',
                'credentials.reset' => 'Reset',
                default => $event->action,
            },
            'actor_name' => $event->actor_name,
            'actor_email' => $event->actor_email,
            'tenant_id' => $event->tenant_id,
            'tenant_name' => $event->tenant_name,
            'subject' => $event->subject,
            'ip_address' => $event->ip_address,
        ];
    }

    private function stamp(?CarbonInterface $at): ?string
    {
        return $at?->timezone(config('app.timezone'))->format('M j, Y g:i A');
    }
}
