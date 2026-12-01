<?php

namespace App\Http\Controllers\Tenant;

use App\Actions\Users\UpdateOwnPassword;
use App\Actions\Users\UpdateOwnProfile;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\UpdateOwnPasswordRequest;
use App\Http\Requests\Tenant\UpdateOwnProfileRequest;
use App\Support\TenantArea;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The signed-in tenant user changes only their own row. Role is not
 * accepted here. Password changes keep this browser's session id and
 * drop every other login.
 */
class AccountController extends Controller
{
    public function edit(Request $request): Response
    {
        $user = $request->user('tenant');

        return Inertia::render('Tenant/Account/Edit', [
            'user' => [
                'name' => $user->name,
                'email' => $user->email,
            ],
        ]);
    }

    public function updateProfile(UpdateOwnProfileRequest $request, UpdateOwnProfile $updateOwnProfile): RedirectResponse
    {
        $updateOwnProfile(
            $request->user('tenant'),
            $request->validated('name'),
            $request->validated('email'),
            $request->validated('current_password'),
        );

        return redirect()
            ->to(TenantArea::route('account.edit'))
            ->with('success', 'Profile updated.');
    }

    public function updatePassword(UpdateOwnPasswordRequest $request, UpdateOwnPassword $updateOwnPassword): RedirectResponse
    {
        $updateOwnPassword(
            $request->user('tenant'),
            $request->validated('current_password'),
            $request->validated('password'),
            $request->session()->getId(),
        );

        return redirect()
            ->to(TenantArea::route('account.edit'))
            ->with('success', 'Password updated.');
    }
}
