<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user('tenant');

        abort_unless($user instanceof User, 403);

        return Inertia::render('Tenant/Dashboard', [
            // The same scope as the contact list. A private contact owned
            // by someone else is not included.
            'contactCount' => Contact::query()->visibleTo($user)->count(),
        ]);
    }
}
