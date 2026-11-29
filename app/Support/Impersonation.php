<?php

namespace App\Support;

use Illuminate\Http\Request;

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
}
