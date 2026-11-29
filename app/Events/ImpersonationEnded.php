<?php

namespace App\Events;

/**
 * Fired when an impersonation is stopped.
 * The audit log listens in a later change. Nothing persists this yet.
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
    ) {}
}
