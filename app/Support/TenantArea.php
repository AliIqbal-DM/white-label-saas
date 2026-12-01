<?php

namespace App\Support;

use App\Models\User;
use RuntimeException;

/**
 * The current tenant area comes from the matched route name, not from the
 * user's role. A request that is refused still names the area it tried to open.
 * users.* and settings exist only under admin.
 */
class TenantArea
{
    public static function current(): ?string
    {
        $name = request()->route()?->getName();

        if (! is_string($name)) {
            return null;
        }

        if (str_starts_with($name, 'tenant.admin.')) {
            return 'admin';
        }

        if (str_starts_with($name, 'tenant.app.')) {
            return 'app';
        }

        return null;
    }

    /**
     * @param  mixed  ...$parameters  One model, or the parameters route() would take.
     */
    public static function route(string $name, mixed ...$parameters): string
    {
        $area = self::current();

        if ($area !== 'admin' && $area !== 'app') {
            throw new RuntimeException('No tenant area is active for ['.$name.'].');
        }

        $params = count($parameters) === 1 ? $parameters[0] : $parameters;

        return route('tenant.'.$area.'.'.$name, $params);
    }

    public static function homeFor(User $user): string
    {
        return route($user->isAdmin() ? 'tenant.admin.dashboard' : 'tenant.app.dashboard');
    }

    /**
     * An intended URL in the other area is ignored after login.
     * /admin is the other area for a user. /app is the other area for an admin.
     */
    public static function belongsToOtherArea(string $url, User $user): bool
    {
        $path = parse_url($url, PHP_URL_PATH);

        if (! is_string($path) || $path === '') {
            return false;
        }

        $path = '/'.ltrim($path, '/');

        if ($user->isAdmin()) {
            return $path === '/app' || str_starts_with($path, '/app/');
        }

        return $path === '/admin' || str_starts_with($path, '/admin/');
    }
}
