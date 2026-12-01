<?php

namespace App\Http\Controllers\Tenant\Admin;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\TenantSettings;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SettingsController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $this->authorize('view', TenantSettings::class);

        $tenant = tenant();

        abort_unless($tenant instanceof Tenant, 403);

        // Domains live on the central tenant row. The owner lives in this tenant's database.
        $tenant->load('domains');
        $owner = User::query()->where('is_owner', true)->first();

        return Inertia::render('Tenant/Admin/Settings', [
            'workspace' => [
                'name' => $tenant->name,
                'domains' => $tenant->domains
                    ->sortByDesc(fn ($domain) => (bool) $domain->is_primary)
                    ->values()
                    ->map(fn ($domain) => [
                        'domain' => $domain->domain,
                        'is_primary' => (bool) $domain->is_primary,
                    ]),
                'owner' => $owner instanceof User ? [
                    'name' => $owner->name,
                    'email' => $owner->email,
                ] : null,
            ],
        ]);
    }
}
