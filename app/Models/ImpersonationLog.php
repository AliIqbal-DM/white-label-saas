<?php

namespace App\Models;

use App\Enums\ImpersonationContext;
use App\Enums\ImpersonationEndReason;
use App\Enums\ImpersonatorType;
use Illuminate\Database\Eloquent\Model;
use LogicException;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * One row per impersonation. Written from tenant requests.
 * CentralConnection keeps the row on the platform database while a tenant
 * is initialized, because the default connection is the tenant one then.
 *
 * Append-only. An update may only set ended_at and ended_reason, and only
 * while ended_at is still null. A delete is refused. Query-builder bulk
 * updates and deletes bypass model events, so nothing in the app may use
 * them on this table.
 */
class ImpersonationLog extends Model
{
    use CentralConnection;

    public $timestamps = false;

    protected $fillable = [
        'tenant_id',
        'tenant_name',
        'context',
        'impersonator_type',
        'impersonator_id',
        'impersonator_name',
        'impersonator_email',
        'target_user_id',
        'target_name',
        'target_email',
        'target_role',
        'started_at',
        'ended_at',
        'ended_reason',
        'ip_address',
        'user_agent',
    ];

    protected function casts(): array
    {
        return [
            'context' => ImpersonationContext::class,
            'impersonator_type' => ImpersonatorType::class,
            'impersonator_id' => 'integer',
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'ended_reason' => ImpersonationEndReason::class,
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (ImpersonationLog $log): void {
            if ($log->getOriginal('ended_at') !== null) {
                throw new LogicException('An impersonation log cannot be changed after it has ended.');
            }

            $forbidden = array_diff(array_keys($log->getDirty()), ['ended_at', 'ended_reason']);

            if ($forbidden !== []) {
                throw new LogicException('An impersonation log can only set ended_at and ended_reason.');
            }
        });

        static::deleting(function (): void {
            throw new LogicException('An impersonation log cannot be deleted.');
        });
    }
}
