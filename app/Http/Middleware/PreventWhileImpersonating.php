<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Impersonation;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * While anyone is impersonating, at any depth, password and email changes
 * are refused on every account, not only the signed-in one. That includes
 * a tenant admin signed in as one of their users, and a central admin
 * signed in as the owner who then signed in as a user.
 *
 * This is stricter than the brief's wording on purpose. An impersonated
 * admin could otherwise set a password or email on someone else and take
 * over that account. Name and role changes stay allowed.
 */
class PreventWhileImpersonating
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Impersonation::active()) {
            return $next($request);
        }

        if ($request->routeIs(
            'tenant.admin.account.password.update',
            'tenant.app.account.password.update',
            'tenant.admin.users.password',
        )) {
            return $this->deny('You cannot change a password while impersonating.');
        }

        if ($request->routeIs(
            'tenant.admin.account.profile.update',
            'tenant.app.account.profile.update',
            'tenant.admin.users.update',
        ) && $this->emailIsChanging($request)) {
            return $this->deny('You cannot change an email address while impersonating.');
        }

        return $next($request);
    }

    private function deny(string $message): Response
    {
        session()->flash('error', $message);

        return response($message, 403);
    }

    private function emailIsChanging(Request $request): bool
    {
        if (! $request->exists('email')) {
            return false;
        }

        $current = $this->currentEmail($request);

        if ($current === null) {
            return true;
        }

        return User::normalizeEmail((string) $request->input('email')) !== $current;
    }

    private function currentEmail(Request $request): ?string
    {
        if ($request->routeIs('tenant.admin.account.profile.update', 'tenant.app.account.profile.update')) {
            $email = $request->user('tenant')?->email;

            return is_string($email) ? User::normalizeEmail($email) : null;
        }

        $user = $request->route('user');

        if (! $user instanceof User) {
            $user = User::query()->find($user);
        }

        if (! $user instanceof User) {
            return null;
        }

        return User::normalizeEmail($user->email);
    }
}
