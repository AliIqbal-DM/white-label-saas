<?php

namespace App\Events;

/**
 * Fired after a token has logged a tenant user in.
 * The audit log listens in a later change. Nothing persists this yet.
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
