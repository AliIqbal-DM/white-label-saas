<?php

namespace App\Listeners;

use App\Events\ImpersonationEnded;
use App\Models\ImpersonationLog;
use App\Support\Impersonation;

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

        $log = ImpersonationLog::query()->find($id);

        if ($log === null || $log->ended_at !== null) {
            return;
        }

        $log->ended_at = $event->endedAt;
        $log->ended_reason = $event->reason;
        $log->save();
    }
}
