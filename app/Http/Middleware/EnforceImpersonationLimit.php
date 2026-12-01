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
 * Ends a chain whose root frame is older than
 * config('impersonation.max_minutes'). The cap is the whole chain: a
 * second hop does not start the hour again. A normal tenant session has
 * no stack and is left alone.
 *
 * A missing or unreadable started_at is treated as over the limit so a
 * tampered session cannot last forever.
 */
class EnforceImpersonationLimit
{
    public function handle(Request $request, Closure $next): Response
    {
        $root = Impersonation::root();

        if ($root === null || ! $this->overLimit($root)) {
            return $next($request);
        }

        return app(EndImpersonation::class)(ImpersonationEndReason::Expired);
    }

    /**
     * @param  array<string, mixed>  $root
     */
    private function overLimit(array $root): bool
    {
        $startedAt = $root['started_at'] ?? null;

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
