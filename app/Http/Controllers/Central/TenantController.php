<?php

namespace App\Http\Controllers\Central;

use App\Actions\Tenants\DeleteTenant;
use App\Enums\TenantRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Central\DeleteTenantRequest;
use App\Http\Requests\Central\IndexTenantsRequest;
use App\Http\Requests\Central\UpdateTenantRequest;
use App\Models\CentralAdmin;
use App\Models\Domain;
use App\Models\ImpersonationLog;
use App\Models\Tenant;
use App\Models\TenantAdminCredential;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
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

    public function show(Request $request, Tenant $tenant): Response
    {
        $this->authorize('view', $tenant);

        $tenant->load('domains');

        $admin = $request->user('central');
        $search = $request->string('search')->trim()->toString();

        return Inertia::render('Central/Tenants/Show', [
            'tenant' => $this->details($tenant),
            'abilities' => $this->abilities($admin, $tenant),
            // Support can view the tenant. The branding screen uses update,
            // so the tab is omitted unless this admin may change the tenant.
            'brandingUrl' => $admin->can('update', $tenant)
                ? route('central.tenants.branding.edit', $tenant)
                : null,
            // The audit log is super-admin only. The link opens it already
            // filtered to this tenant. Support gets null and no link.
            'auditUrl' => $admin->can('viewAny', ImpersonationLog::class)
                ? route('central.impersonations.index', ['tenant' => $tenant->id])
                : null,
            'owner' => $this->owner($tenant),
            'users' => $this->users($tenant, $search),
            'userSearch' => $search,
            'dnsTarget' => (string) config('tenancy.dns_target'),
            // Email and whether a copy exists. Never the password.
            'credentials' => $this->credentials($tenant),
        ]);
    }

    public function edit(Request $request, Tenant $tenant): Response
    {
        $this->authorize('update', $tenant);

        return Inertia::render('Central/Tenants/Edit', [
            'tenant' => [
                'id' => $tenant->id,
                'name' => $tenant->name,
            ],
            'abilities' => $this->abilities($request->user('central'), $tenant),
        ]);
    }

    public function update(UpdateTenantRequest $request, Tenant $tenant): RedirectResponse
    {
        $this->authorize('update', $tenant);

        // The id is the tenant key and the database name is derived from it.
        // A rename must not touch either one.
        $tenant->update([
            'name' => $request->validated('name'),
        ]);

        return redirect()
            ->route('central.tenants.show', $tenant)
            ->with('success', 'Tenant updated.');
    }

    public function destroy(DeleteTenantRequest $request, Tenant $tenant, DeleteTenant $deleteTenant): RedirectResponse
    {
        $this->authorize('delete', $tenant);

        try {
            $deleteTenant($tenant, $request->validated('name'));
        } catch (ValidationException $exception) {
            $message = $exception->errors()['name'][0];

            return back()
                ->withErrors($exception->errors())
                ->with('error', $message);
        }

        return redirect()
            ->route('central.tenants.index')
            ->with('success', 'Tenant deleted.');
    }

    /**
     * @return array{create: bool, update: bool, suspend: bool, reactivate: bool, retryProvisioning: bool, delete: bool, manageDomains: bool, impersonate: bool, revealCredentials: bool, resetCredentials: bool}
     */
    private function abilities(CentralAdmin $admin, Tenant $tenant): array
    {
        return [
            'create' => $admin->can('create', Tenant::class),
            'update' => $admin->can('update', $tenant),
            'suspend' => $admin->can('suspend', $tenant),
            'reactivate' => $admin->can('reactivate', $tenant),
            'retryProvisioning' => $admin->can('retryProvisioning', $tenant),
            'delete' => $admin->can('delete', $tenant),
            'manageDomains' => $admin->can('manageDomains', $tenant),
            'impersonate' => $admin->can('impersonate', $tenant),
            'revealCredentials' => $admin->can('revealCredentials', $tenant),
            'resetCredentials' => $admin->can('resetCredentials', $tenant),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function details(Tenant $tenant): array
    {
        return [
            'id' => $tenant->id,
            'name' => $tenant->name,
            'status' => $tenant->status->value,
            'provisioning_step' => $tenant->provisioning_step,
            'provisioning_error' => $tenant->provisioning_error,
            'created_at' => $tenant->created_at->format('M j, Y'),
            'domains' => $this->domains($tenant),
        ];
    }

    /**
     * @return list<array{id: int, domain: string, is_primary: bool, is_subdomain: bool}>
     */
    private function domains(Tenant $tenant): array
    {
        return $tenant->domains
            ->sortByDesc(fn (Domain $domain) => $domain->is_primary)
            ->values()
            ->map(fn (Domain $domain) => [
                'id' => $domain->id,
                'domain' => $domain->domain,
                'is_primary' => $domain->is_primary,
                'is_subdomain' => $domain->isSubdomain(),
            ])
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function summarize(Tenant $tenant): array
    {
        return [
            ...$this->details($tenant),
            // Counting users opens that tenant's database. A provisioning
            // or failed tenant may not have one yet, so those rows are skipped.
            'users_count' => $this->opensTenantDatabase($tenant)
                ? $tenant->run(fn () => User::query()->count())
                : null,
        ];
    }

    /**
     * The account a central admin can open. Null until the tenant database
     * exists, and null when that database has no owner.
     *
     * @return array{id: int, name: string, email: string}|null
     */
    private function owner(Tenant $tenant): ?array
    {
        if (! $this->opensTenantDatabase($tenant)) {
            return null;
        }

        return $tenant->run(function () {
            $owner = User::query()->where('is_owner', true)->first(['id', 'name', 'email']);

            if (! $owner instanceof User) {
                return null;
            }

            return [
                'id' => $owner->id,
                'name' => $owner->name,
                'email' => $owner->email,
            ];
        });
    }

    /**
     * Read-only. Explicit columns only: the password hash must not leave
     * this tenant's database. At most 25, admins first, then by name.
     * `search` matches name or email.
     *
     * @return list<array{id: int, name: string, email: string, role: string}>
     */
    private function users(Tenant $tenant, string $search): array
    {
        if (! $this->opensTenantDatabase($tenant)) {
            return [];
        }

        return $tenant->run(function () use ($search) {
            return User::query()
                ->select(['id', 'name', 'email', 'role'])
                ->when($search !== '', function ($query) use ($search) {
                    $like = '%'.$this->escapeLike(mb_strtolower($search)).'%';

                    $query->where(function ($query) use ($like) {
                        $query->whereRaw('lower(name) like ?', [$like])
                            ->orWhereRaw('lower(email) like ?', [$like]);
                    });
                })
                ->orderBy('role')
                ->orderBy('name')
                ->limit(25)
                ->get()
                ->map(fn (User $user) => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role instanceof TenantRole ? $user->role->value : (string) $user->role,
                ])
                ->all();
        });
    }

    /**
     * Active tenants only. The password itself is never a page prop.
     *
     * @return array{available: bool, email: string|null, login_url: string|null}|null
     */
    private function credentials(Tenant $tenant): ?array
    {
        if (! $tenant->isActive()) {
            return null;
        }

        $credential = $tenant->adminCredential;
        $available = $credential instanceof TenantAdminCredential && $credential->isReadable();

        return [
            'available' => $available,
            'email' => $available ? $credential->email : null,
            'login_url' => $this->loginUrl($tenant),
        ];
    }

    /**
     * Scheme from APP_URL, host from the primary domain.
     */
    private function loginUrl(Tenant $tenant): ?string
    {
        $domain = $tenant->primaryDomain?->domain;

        if (! is_string($domain) || $domain === '') {
            return null;
        }

        $scheme = parse_url((string) config('app.url'), PHP_URL_SCHEME);

        if (! is_string($scheme) || $scheme === '') {
            $scheme = 'https';
        }

        return $scheme.'://'.$domain.'/login';
    }

    private function opensTenantDatabase(Tenant $tenant): bool
    {
        return $tenant->isActive() || $tenant->isSuspended();
    }

    private function escapeLike(string $value): string
    {
        return addcslashes($value, '\\%_');
    }
}
