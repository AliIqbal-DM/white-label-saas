<?php

namespace App\Http\Controllers\Tenant;

use App\Actions\Users\CreateUser;
use App\Actions\Users\DeleteUser;
use App\Actions\Users\SetUserPassword;
use App\Actions\Users\UpdateUser;
use App\Enums\TenantRole;
use App\Exceptions\ContactReassignmentException;
use App\Exceptions\LastAdminException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\DeleteUserRequest;
use App\Http\Requests\Tenant\SetUserPasswordRequest;
use App\Http\Requests\Tenant\StoreUserRequest;
use App\Http\Requests\Tenant\UpdateUserRequest;
use App\Models\User;
use App\Support\TenantArea;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Tenant users live in the current tenant database. The {user} argument
 * is resolved after tenancy is initialized, so these actions never read
 * another tenant's row.
 */
class UserController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', User::class);

        $actor = $request->user('tenant');
        $search = $request->string('search')->trim()->toString();
        $role = TenantRole::tryFrom($request->string('role')->toString());

        $users = User::query()
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.$this->escapeLike(mb_strtolower($search)).'%';

                $query->where(function ($query) use ($like) {
                    $query->whereRaw('lower(name) like ?', [$like])
                        ->orWhereRaw('lower(email) like ?', [$like]);
                });
            })
            ->when($role !== null, function ($query) use ($role) {
                $query->where('role', $role->value);
            })
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(10)
            ->withQueryString()
            ->through(fn (User $user) => $this->summarize($user, $actor));

        return Inertia::render('Tenant/Users/Index', [
            'users' => $users,
            'filters' => [
                'search' => $search,
                'role' => $role?->value ?? 'all',
            ],
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', User::class);

        return Inertia::render('Tenant/Users/Create', [
            'roles' => $this->roles(),
        ]);
    }

    public function store(StoreUserRequest $request, CreateUser $createUser): RedirectResponse
    {
        $this->authorize('create', User::class);

        $createUser(
            $request->validated('name'),
            $request->validated('email'),
            TenantRole::from($request->validated('role')),
            $request->validated('password'),
        );

        return redirect()
            ->to(TenantArea::route('users.index'))
            ->with('success', 'User created.');
    }

    public function edit(Request $request, User $user): Response
    {
        $this->authorize('update', $user);

        $actor = $request->user('tenant');

        return Inertia::render('Tenant/Users/Edit', [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role->value,
                'is_owner' => $user->isOwner(),
            ],
            'roles' => $this->roles(),
            'ownAccount' => $actor->is($user),
            'canDelete' => $actor->can('delete', $user),
            'canSetPassword' => $actor->can('resetPassword', $user),
            // UserPolicy::impersonate is what the button posts to. It is
            // false for an admin, for your own row, and while impersonating.
            'canImpersonate' => $actor->can('impersonate', $user),
        ]);
    }

    public function update(UpdateUserRequest $request, User $user, UpdateUser $updateUser): RedirectResponse
    {
        $this->authorize('update', $user);

        try {
            $updateUser(
                $user,
                $request->validated('name'),
                $request->validated('email'),
                TenantRole::from($request->validated('role')),
            );
        } catch (LastAdminException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()
            ->to(TenantArea::route('users.index'))
            ->with('success', 'User updated.');
    }

    public function destroy(DeleteUserRequest $request, User $user, DeleteUser $deleteUser): RedirectResponse
    {
        $this->authorize('delete', $user);

        $actor = $request->user('tenant');

        if (! $actor instanceof User) {
            abort(403);
        }

        try {
            $deleteUser($user, $actor);
        } catch (LastAdminException|ContactReassignmentException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()
            ->to(TenantArea::route('users.index'))
            ->with('success', 'User deleted.');
    }

    public function password(SetUserPasswordRequest $request, User $user, SetUserPassword $setUserPassword): RedirectResponse
    {
        $this->authorize('resetPassword', $user);

        $setUserPassword($user, $request->validated('password'));

        return redirect()
            ->to(TenantArea::route('users.edit', $user))
            ->with('success', 'Password updated.');
    }

    /**
     * @return array{id: int, name: string, email: string, role: string, is_owner: bool, created_at: string|null, canDelete: bool, canImpersonate: bool}
     */
    private function summarize(User $user, User $actor): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role->value,
            'is_owner' => $user->isOwner(),
            'created_at' => $user->created_at?->format('M j, Y'),
            'canDelete' => $actor->can('delete', $user),
            // The same ability the impersonate route checks. The page hides
            // the button when this is false.
            'canImpersonate' => $actor->can('impersonate', $user),
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function roles(): array
    {
        return array_map(fn (TenantRole $role) => [
            'value' => $role->value,
            'label' => match ($role) {
                TenantRole::Admin => 'Admin',
                TenantRole::User => 'User',
            },
        ], TenantRole::cases());
    }

    private function escapeLike(string $value): string
    {
        return addcslashes($value, '\\%_');
    }
}
