<?php

namespace App\Events;

/**
 * Fired after a token has logged a tenant user in.
 * RecordImpersonationStarted writes the audit row from this.
 */
class ImpersonationStarted
{
    public function __construct(
        public readonly string $tenantId,
        public readonly string $targetUserId,
        public readonly string $impersonatorType,
        public readonly int $impersonatorId,
        public readonly string $context,
        public readonly string $startedAt,
    ) {}
}
