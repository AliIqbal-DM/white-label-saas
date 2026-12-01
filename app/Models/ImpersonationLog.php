<?php

namespace App\Models;

use App\Enums\ImpersonationContext;
use App\Enums\ImpersonationEndReason;
use App\Enums\ImpersonatorType;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * One row per impersonation. Written from tenant requests.
 * CentralConnection keeps the row on the platform database while a tenant
 * is initialized, because the default connection is the tenant one then.
 *
 * Append-only. An update may only set ended_at and ended_reason, and only
 * while ended_at is still null. A delete is refused. Query-builder updates
 * bypass these model events. markEnded() is the one deliberate bypass: it
 * can only set those two columns, and only where ended_at is still null,
 * so a second caller cannot change the first ending.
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
        'real_actor_type',
        'real_actor_id',
        'real_actor_name',
        'real_actor_email',
        'parent_log_id',
        'depth',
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
            'real_actor_type' => ImpersonatorType::class,
            'real_actor_id' => 'integer',
            'parent_log_id' => 'integer',
            'depth' => 'integer',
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

    /**
     * The hop this one was started under. Null for the first hop.
     *
     * @return BelongsTo<ImpersonationLog, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_log_id');
    }

    /**
     * Close one open row. The WHERE clause is the lock: a row that already
     * has ended_at is left untouched, and this returns false.
     */
    public static function markEnded(int $id, ImpersonationEndReason $reason, ?CarbonInterface $at = null): bool
    {
        $updated = static::query()
            ->whereKey($id)
            ->whereNull('ended_at')
            ->update([
                'ended_at' => $at ?? now(),
                'ended_reason' => $reason->value,
            ]);

        return $updated > 0;
    }
}
