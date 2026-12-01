<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Append-only. An update or a delete throws. Query-builder updates bypass
 * these model events, the same way they do on an impersonation log.
 */
class AuditEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'action',
        'actor_type',
        'actor_id',
        'actor_name',
        'actor_email',
        'tenant_id',
        'tenant_name',
        'subject',
        'ip_address',
        'user_agent',
    ];

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('An audit event cannot be changed.');
        });

        static::deleting(function (): void {
            throw new LogicException('An audit event cannot be deleted.');
        });
    }
}
