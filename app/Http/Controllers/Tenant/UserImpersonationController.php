<?php

namespace App\Http\Controllers\Tenant;

use App\Actions\Impersonation\StartTenantImpersonation;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * {user} is bound from this tenant's database. An id that exists only in
 * another tenant is a 404 here, and the same numeric id is a different row.
 */
class UserImpersonationController extends Controller
{
    public function store(Request $request, User $user, StartTenantImpersonation $start): RedirectResponse
    {
        $admin = $request->user('tenant');

        if (! $admin instanceof User) {
            abort(403);
        }

        $this->authorize('impersonate', $user);

        return $start($admin, $user);
    }
}
