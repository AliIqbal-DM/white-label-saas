<?php

namespace App\Events;

use App\Enums\ImpersonationEndReason;

/**
 * Fired when an impersonation is stopped, logged out, or expired.
 * RecordImpersonationEnded closes the audit row from the session id.
 */
class ImpersonationEnded
{
    public function __construct(
        public readonly string $tenantId,
        public readonly string $targetUserId,
        public readonly string $impersonatorType,
        public readonly int $impersonatorId,
        public readonly string $context,
        public readonly string $startedAt,
        public readonly string $endedAt,
        public readonly ImpersonationEndReason $reason,
    ) {}
}
