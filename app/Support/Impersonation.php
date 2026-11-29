<?php

namespace App\Support;

use Illuminate\Http\Request;
use RuntimeException;

/**
 * stancl v3.10.1 has no isImpersonating() helper. This session array is
 * the source of truth for an impersonation that is in progress.
 */
class Impersonation
{
    public const KEY = 'impersonation';

    public static function active(): bool
    {
        return self::current() !== null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function current(): ?array
    {
        $request = request();

        if (! $request instanceof Request || ! $request->hasSession()) {
            return null;
        }

        $value = $request->session()->get(self::KEY);

        return is_array($value) ? $value : null;
    }

    /**
     * @param  array<string, mixed>  $details
     */
    public static function remember(array $details): void
    {
        request()->session()->put(self::KEY, $details);
    }

    public static function forget(): void
    {
        request()->session()->forget(self::KEY);
    }

    /**
     * The audit row id lives on the session record so the end listener can
     * find it after the request that started the impersonation has finished.
     */
    public static function attachAuditLog(int $id): void
    {
        $current = self::current();

        if ($current === null) {
            throw new RuntimeException('There is no impersonation session to attach an audit log to.');
        }

        $current['audit_log_id'] = $id;

        self::remember($current);
    }

    public static function auditLogId(): ?int
    {
        $id = self::current()['audit_log_id'] ?? null;

        if (is_int($id)) {
            return $id;
        }

        if (is_string($id) && ctype_digit($id)) {
            return (int) $id;
        }

        return null;
    }
}
