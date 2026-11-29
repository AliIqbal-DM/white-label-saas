<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Stancl\Tenancy\Database\Models\ImpersonationToken;

/**
 * Tokens expire after 60 seconds and are single-use. This deletes rows
 * that were never redeemed so the central table does not keep them.
 */
class PruneImpersonationTokens extends Command
{
    protected $signature = 'impersonation:prune';

    protected $description = 'Delete impersonation tokens older than five minutes';

    public function handle(): int
    {
        $deleted = ImpersonationToken::query()
            ->where('created_at', '<', now()->subMinutes(5))
            ->delete();

        $this->info("Deleted {$deleted} impersonation tokens.");

        return self::SUCCESS;
    }
}
