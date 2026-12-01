<?php

namespace App\Http\Controllers\Tenant\App;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\ContactImport;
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

        return Inertia::render('Tenant/App/Dashboard', [
            // visibleTo is this user's own contacts plus shared ones.
            // Owned rows are "mine". Shared rows owned by someone else are "shared with me".
            'myContactCount' => Contact::query()->visibleTo($user)->where('owner_id', $user->id)->count(),
            'sharedWithMeCount' => Contact::query()
                ->visibleTo($user)
                ->where('is_shared', true)
                ->where('owner_id', '!=', $user->id)
                ->count(),
            'recentImports' => ContactImport::query()
                ->where('user_id', $user->id)
                ->latest('id')
                ->limit(5)
                ->get()
                ->map(fn (ContactImport $import) => [
                    'id' => $import->id,
                    'original_filename' => $import->original_filename,
                    'status' => $import->status->value,
                    'created_at' => $import->created_at?->format('M j, Y'),
                ])
                ->all(),
        ]);
    }
}
