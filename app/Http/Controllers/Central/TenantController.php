<?php

namespace App\Http\Controllers\Central;

use App\Http\Controllers\Controller;
use App\Http\Requests\Central\IndexTenantsRequest;
use App\Models\CentralAdmin;
use App\Models\Domain;
use App\Models\Tenant;
use App\Models\User;
use Inertia\Inertia;
use Inertia\Response;

class TenantController extends Controller
{
    public function index(IndexTenantsRequest $request): Response
    {
        $this->authorize('viewAny', Tenant::class);

        $search = $request->string('search')->trim()->toString();
        $status = $request->string('status')->toString() ?: 'all';

        $tenants = Tenant::query()
            ->with('domains')
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.$this->escapeLike($search).'%';

                $query->where(function ($query) use ($like) {
                    $query->where('name', 'like', $like)
                        ->orWhere('id', 'like', $like)
                        ->orWhereHas('domains', function ($query) use ($like) {
                            $query->where('domain', 'like', $like);
                        });
                });
            })
            ->when($status !== 'all', function ($query) use ($status) {
                $query->where('status', $status);
            })
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString()
            ->through(fn (Tenant $tenant) => $this->summarize($tenant));

        return Inertia::render('Central/Tenants/Index', [
            'tenants' => $tenants,
            'filters' => [
                'search' => $search,
                'status' => $status,
            ],
            // One object covers every row: the policy checks the admin's role,
            // not which tenant is on the line.
            'abilities' => $this->abilities($request->user('central'), new Tenant),
        ]);
    }

    /**
     * @return array{create: bool, update: bool, suspend: bool, reactivate: bool, delete: bool, manageDomains: bool}
     */
    private function abilities(CentralAdmin $admin, Tenant $tenant): array
    {
        return [
            'create' => $admin->can('create', Tenant::class),
            'update' => $admin->can('update', $tenant),
            'suspend' => $admin->can('suspend', $tenant),
            'reactivate' => $admin->can('reactivate', $tenant),
            'delete' => $admin->can('delete', $tenant),
            'manageDomains' => $admin->can('manageDomains', $tenant),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function summarize(Tenant $tenant): array
    {
        return [
            'id' => $tenant->id,
            'name' => $tenant->name,
            'status' => $tenant->status->value,
            'created_at' => $tenant->created_at->format('M j, Y'),
            'domains' => $tenant->domains
                ->sortByDesc(fn (Domain $domain) => $domain->is_primary)
                ->values()
                ->map(fn (Domain $domain) => [
                    'id' => $domain->id,
                    'domain' => $domain->domain,
                    'is_primary' => $domain->is_primary,
                ])
                ->all(),
            // Counting users opens that tenant's database. Only the tenants
            // on this page are counted, so the cost stays at one connection
            // per row instead of every tenant on the platform.
            'users_count' => $tenant->run(fn () => User::query()->count()),
        ];
    }

    private function escapeLike(string $value): string
    {
        return addcslashes($value, '\\%_');
    }
}
