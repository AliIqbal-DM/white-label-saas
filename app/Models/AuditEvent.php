<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * Append-only. An update or a delete throws. Query-builder updates bypass
 * these model events, the same way they do on an impersonation log.
 *
 * CentralConnection: a reset reads the owner with Tenant::run(), which
 * initializes tenancy. This row is written in that same request and has
 * to stay on the central database.
 */
class AuditEvent extends Model
{
    use CentralConnection;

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
