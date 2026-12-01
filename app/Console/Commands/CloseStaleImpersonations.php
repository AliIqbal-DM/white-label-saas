<?php

namespace App\Console\Commands;

use App\Enums\ImpersonationEndReason;
use App\Models\ImpersonationLog;
use Illuminate\Console\Command;

/**
 * Closes audit rows the browser never came back to finish.
 * The middleware ends a live session at max_minutes. This waits another
 * 10 minutes so it does not race that request, then sets ended_at to the
 * moment the limit was reached.
 *
 * Each row is closed with markEnded(), which sets only the two end
 * columns and only while the row is still open. A child hop is just
 * another open row, so it is closed the same way.
 */
class CloseStaleImpersonations extends Command
{
    protected $signature = 'impersonation:close-stale';

    protected $description = 'Close impersonation logs that were never ended';

    public function handle(): int
    {
        $max = (int) config('impersonation.max_minutes');
        // now() is mutable. copy() so the cutoff is not written back onto the clock.
        $cutoff = now()->copy()->subMinutes($max + 10);
        $closed = 0;

        ImpersonationLog::query()
            ->whereNull('ended_at')
            ->where('started_at', '<', $cutoff)
            ->orderBy('id')
            ->lazyById()
            ->each(function (ImpersonationLog $log) use ($max, &$closed): void {
                $endedAt = $log->started_at->copy()->addMinutes($max);

                if (ImpersonationLog::markEnded((int) $log->getKey(), ImpersonationEndReason::Expired, $endedAt)) {
                    $closed++;
                }
            });

        $this->info("Closed {$closed} stale impersonation logs.");

        return self::SUCCESS;
    }
}
