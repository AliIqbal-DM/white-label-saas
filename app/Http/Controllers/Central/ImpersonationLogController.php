<?php

namespace App\Http\Controllers\Central;

use App\Enums\ImpersonationContext;
use App\Enums\ImpersonationEndReason;
use App\Enums\ImpersonatorType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Central\IndexImpersonationLogsRequest;
use App\Models\ImpersonationLog;
use Carbon\CarbonInterface;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Read-only. Rows are written from tenant requests onto the central
 * connection, and tenant_name is copied onto the row, so this list still
 * shows a tenant after that tenant is deleted. There is no update or
 * delete route: the model refuses both.
 */
class ImpersonationLogController extends Controller
{
    public function index(IndexImpersonationLogsRequest $request): Response
    {
        $this->authorize('viewAny', ImpersonationLog::class);

        $tenant = $request->validated('tenant') ?? '';
        $context = $request->validated('context') ?? 'all';
        $status = $request->validated('status') ?? 'all';
        $search = trim((string) ($request->validated('search') ?? ''));

        $logs = ImpersonationLog::query()
            ->with('parent')
            ->when($tenant !== '', function ($query) use ($tenant) {
                $query->where('tenant_id', $tenant);
            })
            ->when($context !== 'all', function ($query) use ($context) {
                $query->where('context', $context);
            })
            ->when($status === 'open', function ($query) {
                $query->whereNull('ended_at');
            })
            ->when($status === 'ended', function ($query) {
                $query->whereNotNull('ended_at');
            })
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.$this->escapeLike(mb_strtolower($search)).'%';

                $query->where(function ($query) use ($like) {
                    foreach (['impersonator_name', 'impersonator_email', 'real_actor_name', 'real_actor_email', 'target_name', 'target_email'] as $column) {
                        $query->orWhereRaw('lower('.$column.') like ?', [$like]);
                    }
                });
            })
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (ImpersonationLog $log) => $this->summarize($log));

        return Inertia::render('Central/Impersonations/Index', [
            'logs' => $logs,
            'filters' => [
                'tenant' => $tenant,
                'context' => $context,
                'status' => $status,
                'search' => $search,
            ],
            'tenants' => $this->tenants(),
        ]);
    }

    /**
     * One option per tenant id that has a row. The name is the one stored
     * on the newest row, which remains after the tenant itself is gone.
     *
     * @return list<array{id: string, name: string}>
     */
    private function tenants(): array
    {
        return ImpersonationLog::query()
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->get(['tenant_id', 'tenant_name'])
            ->unique('tenant_id')
            ->sortBy('tenant_name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->map(fn (ImpersonationLog $log) => [
                'id' => $log->tenant_id,
                'name' => $log->tenant_name,
            ])
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function summarize(ImpersonationLog $log): array
    {
        $open = $log->ended_at === null;

        return [
            'id' => $log->id,
            'started_at' => $this->stamp($log->started_at),
            'ended_at' => $open ? null : $this->stamp($log->ended_at),
            'ended_label' => $open ? 'Open' : $this->stamp($log->ended_at),
            'open' => $open,
            'duration' => $this->duration($log->started_at, $log->ended_at),
            'impersonator_name' => $log->impersonator_name,
            'impersonator_email' => $log->impersonator_email,
            'impersonator_type' => $log->impersonator_type->value,
            'impersonator_label' => match ($log->impersonator_type) {
                ImpersonatorType::CentralAdmin => 'Central admin',
                ImpersonatorType::TenantUser => 'Tenant admin',
            },
            'target_name' => $log->target_name,
            'target_email' => $log->target_email,
            'target_role' => $log->target_role,
            'target_role_label' => match ($log->target_role) {
                'admin' => 'Admin',
                'user' => 'User',
                default => $log->target_role,
            },
            'tenant_id' => $log->tenant_id,
            'tenant_name' => $log->tenant_name,
            'real_actor_name' => $log->real_actor_name,
            'real_actor_email' => $log->real_actor_email,
            'real_actor_label' => match ($log->real_actor_type) {
                ImpersonatorType::CentralAdmin => 'Central admin',
                ImpersonatorType::TenantUser => 'Tenant admin',
                null => null,
            },
            'depth' => (int) ($log->depth ?? 1),
            'parent_log_id' => $log->parent_log_id,
            'via' => $this->via($log),
            'context' => $log->context->value,
            'context_label' => match ($log->context) {
                ImpersonationContext::Central => 'Central',
                ImpersonationContext::Tenant => 'Tenant',
            },
            'ended_reason' => $log->ended_reason?->value,
            'ended_reason_label' => match ($log->ended_reason) {
                ImpersonationEndReason::Stopped => 'Stopped',
                ImpersonationEndReason::LoggedOut => 'Logged out',
                ImpersonationEndReason::Expired => 'Expired',
                null => null,
            },
            'ip_address' => $log->ip_address,
        ];
    }

    private function via(ImpersonationLog $log): ?string
    {
        $parent = $log->parent;

        if (! $parent instanceof ImpersonationLog) {
            return null;
        }

        $kind = $parent->context === ImpersonationContext::Central ? 'central' : 'admin';

        return '↳ via '.$parent->impersonator_name.' ('.$kind.')';
    }

    private function stamp(?CarbonInterface $at): ?string
    {
        return $at?->timezone(config('app.timezone'))->format('M j, Y g:i A');
    }

    private function duration(?CarbonInterface $started, ?CarbonInterface $ended): ?string
    {
        if ($started === null || $ended === null) {
            return null;
        }

        $seconds = abs($ended->getTimestamp() - $started->getTimestamp());

        if ($seconds < 60) {
            return $seconds === 1 ? '1 second' : $seconds.' seconds';
        }

        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);
        $parts = [];

        if ($hours === 1) {
            $parts[] = '1 hour';
        } elseif ($hours > 1) {
            $parts[] = $hours.' hours';
        }

        if ($minutes === 1) {
            $parts[] = '1 minute';
        } elseif ($minutes > 1) {
            $parts[] = $minutes.' minutes';
        }

        return implode(' ', $parts);
    }

    private function escapeLike(string $value): string
    {
        return addcslashes($value, '\\%_');
    }
}
