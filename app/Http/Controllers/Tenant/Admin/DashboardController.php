<?php

namespace App\Http\Controllers\Tenant\Admin;

use App\Enums\ImportStatus;
use App\Enums\TenantRole;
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

        $counts = [];

        foreach (ContactImport::query()
            ->where('created_at', '>=', now()->subDays(7))
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->get() as $row) {
            $status = $row->status instanceof ImportStatus ? $row->status->value : (string) $row->status;
            $counts[$status] = (int) $row->total;
        }

        $recentImports = [];

        foreach (ImportStatus::cases() as $status) {
            $recentImports[] = [
                'status' => $status->value,
                'label' => match ($status) {
                    ImportStatus::Pending => 'Pending',
                    ImportStatus::Processing => 'Processing',
                    ImportStatus::Completed => 'Completed',
                    ImportStatus::Failed => 'Failed',
                },
                'count' => $counts[$status->value] ?? 0,
            ];
        }

        return Inertia::render('Tenant/Admin/Dashboard', [
            'userCount' => User::query()->count(),
            'adminCount' => User::query()->where('role', TenantRole::Admin)->count(),
            // visibleTo is every contact for an admin. Shared is the subset marked shared.
            'contactCount' => Contact::query()->visibleTo($user)->count(),
            'sharedContactCount' => Contact::query()->visibleTo($user)->where('is_shared', true)->count(),
            'recentImports' => $recentImports,
        ]);
    }
}
