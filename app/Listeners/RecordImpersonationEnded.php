<?php

namespace App\Listeners;

use App\Events\ImpersonationEnded;
use App\Models\ImpersonationLog;
use App\Support\Impersonation;
use Illuminate\Support\Carbon;

/**
 * Closes the audit row once. A session with no audit id is ignored so a
 * missing record cannot turn Stop or Log out into an error.
 */
class RecordImpersonationEnded
{
    public function handle(ImpersonationEnded $event): void
    {
        $id = Impersonation::auditLogId();

        if ($id === null) {
            return;
        }

        // markEnded is atomic. A row that is already closed, or missing,
        // comes back false and Stop still finishes.
        ImpersonationLog::markEnded($id, $event->reason, Carbon::parse($event->endedAt));
    }
}
