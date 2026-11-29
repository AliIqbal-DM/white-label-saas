<?php

namespace App\Http\Middleware;

use App\Actions\Impersonation\EndImpersonation;
use App\Enums\ImpersonationEndReason;
use App\Support\Impersonation;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Ends an impersonation whose session record is older than
 * config('impersonation.max_minutes'). A normal tenant session has no
 * record and is left alone. The redirect goes to the central tenant page,
 * which EndImpersonation does with Inertia::location because this request
 * is still on the tenant host.
 *
 * A missing or unreadable started_at is treated as over the limit so a
 * tampered session cannot last forever.
 */
class EnforceImpersonationLimit
{
    public function handle(Request $request, Closure $next): Response
    {
        $current = Impersonation::current();

        if ($current === null || ! $this->overLimit($current)) {
            return $next($request);
        }

        return app(EndImpersonation::class)(ImpersonationEndReason::Expired);
    }

    /**
     * @param  array<string, mixed>  $current
     */
    private function overLimit(array $current): bool
    {
        $startedAt = $current['started_at'] ?? null;

        if (! is_string($startedAt) || $startedAt === '') {
            return true;
        }

        try {
            $started = Carbon::parse($startedAt);
        } catch (Throwable) {
            return true;
        }

        $max = (int) config('impersonation.max_minutes');

        // now() is mutable. copy() so this check does not move the clock.
        return $started->lt(now()->copy()->subMinutes($max));
    }
}
