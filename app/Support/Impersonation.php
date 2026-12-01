<?php

namespace App\Support;

use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * The session stack for an impersonation chain. Oldest frame first.
 * At most two frames: a central admin as the tenant owner, then that
 * owner as a tenant user.
 *
 * loginUsingId() migrates the session to a new id but keeps its data,
 * so the stack survives the user switch. Push before the switch that
 * starts a hop, and pop before the switch that leaves one, so the new
 * session has the stack that hop should keep.
 */
class Impersonation
{
    public const KEY = 'impersonation_stack';

    public const MAX_DEPTH = 2;

    public static function active(): bool
    {
        return self::depth() > 0;
    }

    public static function depth(): int
    {
        return count(self::frames());
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function frames(): array
    {
        $request = request();

        if (! $request instanceof Request || ! $request->hasSession()) {
            return [];
        }

        $value = $request->session()->get(self::KEY);

        if (! is_array($value)) {
            return [];
        }

        $frames = [];

        foreach ($value as $frame) {
            if (is_array($frame)) {
                $frames[] = $frame;
            }
        }

        return $frames;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function top(): ?array
    {
        $frames = self::frames();

        if ($frames === []) {
            return null;
        }

        return $frames[array_key_last($frames)];
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function root(): ?array
    {
        $frames = self::frames();

        return $frames[0] ?? null;
    }

    /**
     * @param  array<string, mixed>  $frame
     */
    public static function push(array $frame): void
    {
        $frames = self::frames();

        if (count($frames) >= self::MAX_DEPTH) {
            throw new RuntimeException('An impersonation stack cannot be deeper than '.self::MAX_DEPTH.'.');
        }

        $frames[] = $frame;

        self::session()->put(self::KEY, $frames);
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function pop(): ?array
    {
        $frames = self::frames();

        if ($frames === []) {
            return null;
        }

        $top = array_pop($frames);

        if ($frames === []) {
            self::session()->forget(self::KEY);
        } else {
            self::session()->put(self::KEY, array_values($frames));
        }

        return $top;
    }

    public static function clear(): void
    {
        $request = request();

        if ($request instanceof Request && $request->hasSession()) {
            $request->session()->forget(self::KEY);
        }
    }

    /**
     * The audit row id lives on the top frame so the end listener closes
     * that hop, not the one underneath it.
     */
    public static function attachAuditLog(int $id): void
    {
        $frames = self::frames();

        if ($frames === []) {
            throw new RuntimeException('There is no impersonation session to attach an audit log to.');
        }

        $frames[array_key_last($frames)]['audit_log_id'] = $id;

        self::session()->put(self::KEY, $frames);
    }

    public static function auditLogId(): ?int
    {
        return self::normalizeId(self::top()['audit_log_id'] ?? null);
    }

    /**
     * The person who started the chain. Every hop records this as the real actor.
     *
     * @return array{name: mixed, email: mixed, type: mixed, id: int|null}|null
     */
    public static function realActor(): ?array
    {
        $root = self::root();

        if ($root === null) {
            return null;
        }

        return [
            'name' => $root['impersonator_name'] ?? null,
            'email' => $root['impersonator_email'] ?? null,
            'type' => $root['impersonator_type'] ?? null,
            'id' => self::normalizeId($root['impersonator_id'] ?? null),
        ];
    }

    private static function session(): Session
    {
        $request = request();

        if (! $request instanceof Request || ! $request->hasSession()) {
            throw new RuntimeException('There is no session to store an impersonation stack.');
        }

        return $request->session();
    }

    private static function normalizeId(mixed $id): ?int
    {
        if (is_int($id)) {
            return $id;
        }

        if (is_string($id) && ctype_digit($id)) {
            return (int) $id;
        }

        return null;
    }
}
