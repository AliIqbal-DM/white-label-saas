<?php

namespace Tests\Tenancy;

use App\Enums\CentralRole;
use App\Enums\TenantRole;
use App\Enums\TenantStatus;
use App\Models\CentralAdmin;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

class TenantUserPagesTest extends TenantTestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_an_admin_can_search_filter_and_page_users(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-15 12:00:00'));

        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'name' => 'Ada',
            'email' => 'ada@acme.test',
        ]);

        $tenant->run(function () {
            foreach (range(1, 11) as $number) {
                User::factory()->user()->create([
                    'name' => sprintf('Member %02d', $number),
                    'email' => sprintf('member%02d@acme.test', $number),
                ]);
            }

            User::factory()->user()->create([
                'name' => 'Zoe Email',
                'email' => 'findme@acme.test',
            ]);
        });

        $this->login('acme.platform.test', 'ada@acme.test');

        $this->get('http://acme.platform.test/admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.name', 'Ada')
                ->where('auth.user.role', 'admin')
                ->where('auth.abilities.users', true));

        $this->get('http://acme.platform.test/admin/users')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tenant/Users/Index')
                ->where('filters.search', '')
                ->where('filters.role', 'all')
                ->where('users.per_page', 10)
                ->where('users.total', 13)
                ->where('users.data.0.email', 'ada@acme.test')
                ->where('users.data.0.role', 'admin')
                ->where('users.data.0.created_at', 'Jun 15, 2026')
                ->where('users.data.0.canDelete', false)
                ->where('users.data.1.email', 'member01@acme.test')
                ->where('users.data.1.role', 'user')
                ->where('users.data.1.canDelete', true));

        $this->get('http://acme.platform.test/admin/users?search=member&role=user')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tenant/Users/Index')
                ->where('filters.search', 'member')
                ->where('filters.role', 'user')
                ->where('users.per_page', 10)
                ->where('users.total', 11)
                ->where('users.current_page', 1)
                ->has('users.data', 10)
                ->where('users.data.0.email', 'member01@acme.test')
                ->where('users.next_page_url', fn ($url) => is_string($url)
                    && str_contains($url, 'page=2')
                    && str_contains($url, 'search=member')
                    && str_contains($url, 'role=user')));

        $this->get('http://acme.platform.test/admin/users?search=member&role=user&page=2')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('users.current_page', 2)
                ->has('users.data', 1)
                ->where('users.data.0.email', 'member11@acme.test')
                ->where('users.prev_page_url', fn ($url) => is_string($url)
                    && str_contains($url, 'search=member')
                    && str_contains($url, 'role=user')));

        $this->get('http://acme.platform.test/admin/users?search=findme@acme.test')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('users.total', 1)
                ->where('users.data.0.name', 'Zoe Email')
                ->where('users.data.0.email', 'findme@acme.test'));

        $this->get('http://acme.platform.test/admin/users?role=admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('users.total', 1)
                ->where('users.data.0.email', 'ada@acme.test'));
    }

    public function test_an_admin_can_create_update_and_delete_a_user(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'name' => 'Ada',
            'email' => 'ada@acme.test',
        ]);

        $this->login('acme.platform.test', 'ada@acme.test');

        $this->get('http://acme.platform.test/admin/users/create')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tenant/Users/Create')
                ->where('roles.0.value', 'admin')
                ->where('roles.1.value', 'user'));

        $this->post('http://acme.platform.test/admin/users', [
            'name' => '  Bea  ',
            'email' => '  Bea@Acme.test  ',
            'role' => 'user',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertRedirect('http://acme.platform.test/admin/users')
            ->assertSessionHas('success', 'User created.');

        $beaId = $tenant->run(function () {
            $bea = User::query()->where('email', 'bea@acme.test')->firstOrFail();

            $this->assertSame('Bea', $bea->name);
            $this->assertTrue($bea->isUser());
            $this->assertTrue(Hash::check('password', $bea->password));

            return $bea->id;
        });

        $this->followingRedirects()
            ->from('http://acme.platform.test/admin/users/create')
            ->post('http://acme.platform.test/admin/users', [
                'name' => 'Bea Again',
                'email' => 'bea@acme.test',
                'role' => 'user',
                'password' => 'password',
                'password_confirmation' => 'password',
            ])
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tenant/Users/Create')
                ->where('errors.email', 'The email has already been taken.'));

        $this->get('http://acme.platform.test/admin/users/'.$beaId.'/edit')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tenant/Users/Edit')
                ->where('user.id', $beaId)
                ->where('user.name', 'Bea')
                ->where('user.email', 'bea@acme.test')
                ->where('user.role', 'user')
                ->where('ownAccount', false)
                ->where('canDelete', true)
                ->where('canSetPassword', true));

        $adminId = $tenant->run(fn () => User::query()->where('email', 'ada@acme.test')->firstOrFail()->id);

        $this->get('http://acme.platform.test/admin/users/'.$adminId.'/edit')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('ownAccount', true)
                ->where('canDelete', false)
                ->where('canSetPassword', false));

        $this->put('http://acme.platform.test/admin/users/'.$beaId, [
            'name' => 'Bea Admin',
            'email' => 'bea.admin@acme.test',
            'role' => 'admin',
        ])->assertRedirect('http://acme.platform.test/admin/users')
            ->assertSessionHas('success', 'User updated.');

        $tenant->run(function () use ($beaId) {
            $bea = User::query()->findOrFail($beaId);

            $this->assertSame('Bea Admin', $bea->name);
            $this->assertSame('bea.admin@acme.test', $bea->email);
            $this->assertTrue($bea->isAdmin());
        });

        $this->delete('http://acme.platform.test/admin/users/'.$adminId)
            ->assertForbidden();

        $tenant->run(function () {
            $this->assertNotNull(User::query()->where('email', 'ada@acme.test')->first());
        });

        $this->delete('http://acme.platform.test/admin/users/'.$beaId)
            ->assertRedirect('http://acme.platform.test/admin/users')
            ->assertSessionHas('success', 'User deleted.');

        $tenant->run(function () use ($beaId) {
            $this->assertNull(User::query()->find($beaId));
        });
    }

    public function test_an_admin_sets_another_users_password_but_not_their_own(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'email' => 'ada@acme.test',
        ]);

        $ids = $tenant->run(function () {
            $bea = User::factory()->user()->create([
                'name' => 'Bea',
                'email' => 'bea@acme.test',
                'password' => 'password',
            ]);

            return [
                'admin' => User::query()->where('email', 'ada@acme.test')->firstOrFail()->id,
                'bea' => $bea->id,
            ];
        });

        $this->login('acme.platform.test', 'ada@acme.test');

        $this->put('http://acme.platform.test/admin/users/'.$ids['admin'].'/password', [
            'password' => 'stolen-password',
            'password_confirmation' => 'stolen-password',
        ])->assertForbidden();

        $this->put('http://acme.platform.test/admin/users/'.$ids['bea'].'/password', [
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])->assertRedirect('http://acme.platform.test/admin/users/'.$ids['bea'].'/edit')
            ->assertSessionHas('success', 'Password updated.');

        $tenant->run(function () use ($ids) {
            $admin = User::query()->findOrFail($ids['admin']);
            $bea = User::query()->findOrFail($ids['bea']);

            $this->assertTrue(Hash::check('password', $admin->password));
            $this->assertFalse(Hash::check('stolen-password', $admin->password));
            $this->assertTrue(Hash::check('new-password', $bea->password));
        });

        $this->flushSession();
        $this->app['auth']->forgetGuards();

        $this->post('http://acme.platform.test/login', [
            'email' => 'bea@acme.test',
            'password' => 'new-password',
        ])->assertRedirect(route('tenant.app.dashboard'));
    }

    public function test_the_only_admin_cannot_be_demoted_and_the_page_shows_why(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'name' => 'Ada',
            'email' => 'ada@acme.test',
        ]);

        $adminId = $tenant->run(fn () => User::query()->where('email', 'ada@acme.test')->firstOrFail()->id);

        $this->login('acme.platform.test', 'ada@acme.test');

        $this->followingRedirects()
            ->from('http://acme.platform.test/admin/users/'.$adminId.'/edit')
            ->put('http://acme.platform.test/admin/users/'.$adminId, [
                'name' => 'Renamed',
                'email' => 'ada@acme.test',
                'role' => 'user',
            ])
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tenant/Users/Edit')
                ->where('flash.error', 'This tenant must keep at least one admin.')
                ->where('user.name', 'Ada')
                ->where('user.role', 'admin'));

        $tenant->run(function () {
            $admin = User::query()->where('email', 'ada@acme.test')->firstOrFail();

            $this->assertSame('Ada', $admin->name);
            $this->assertTrue($admin->isAdmin());
        });
    }

    public function test_deleting_the_last_admin_shows_the_error_on_the_page(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'name' => 'Ada',
            'email' => 'ada@acme.test',
        ]);

        $adminId = $tenant->run(fn () => User::query()->where('email', 'ada@acme.test')->firstOrFail()->id);

        $this->login('acme.platform.test', 'ada@acme.test');

        // The policy refuses deleting yourself, so a normal request never
        // reaches the last-admin guard. Allow the ability for this request
        // and let that guard supply the message the page shows.
        Gate::before(fn () => true);

        $this->followingRedirects()
            ->from('http://acme.platform.test/admin/users')
            ->delete('http://acme.platform.test/admin/users/'.$adminId)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tenant/Users/Index')
                ->where('flash.error', 'This tenant must keep at least one admin.'));

        $tenant->run(function () {
            $this->assertTrue(User::query()->where('email', 'ada@acme.test')->firstOrFail()->isAdmin());
        });
    }

    public function test_a_tenant_user_cannot_manage_users(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'email' => 'ada@acme.test',
        ]);

        $memberId = $tenant->run(function () {
            return User::factory()->user()->create([
                'name' => 'Bea',
                'email' => 'bea@acme.test',
                'password' => 'password',
            ])->id;
        });

        $this->login('acme.platform.test', 'bea@acme.test');

        $this->get('http://acme.platform.test/app')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tenant/App/Dashboard')
                ->where('auth.user.role', 'user')
                ->where('auth.abilities.users', false));

        $before = $tenant->run(fn () => User::query()->count());

        foreach ([
            ['get', 'admin/users'],
            ['get', 'admin/users/create'],
            ['post', 'admin/users'],
            ['get', 'admin/users/'.$memberId.'/edit'],
            ['put', 'admin/users/'.$memberId],
            ['delete', 'admin/users/'.$memberId],
            ['put', 'admin/users/'.$memberId.'/password'],
        ] as [$method, $path]) {
            $this->{$method}('http://acme.platform.test/'.$path)->assertForbidden();
        }

        $this->assertSame($before, $tenant->run(fn () => User::query()->count()));
    }

    public function test_guests_are_redirected_to_tenant_login(): void
    {
        $this->createTenant('acme', 'acme.platform.test');

        foreach ([
            ['get', 'admin/users'],
            ['get', 'admin/users/create'],
            ['post', 'admin/users'],
            ['get', 'admin/users/1/edit'],
            ['put', 'admin/users/1'],
            ['delete', 'admin/users/1'],
            ['put', 'admin/users/1/password'],
        ] as [$method, $path]) {
            $this->{$method}('http://acme.platform.test/'.$path)
                ->assertRedirect(route('tenant.login'));
        }

        $this->assertGuest('tenant');
    }

    public function test_a_central_admin_session_is_a_guest_on_tenant_user_routes(): void
    {
        CentralAdmin::factory()->create([
            'email' => 'admin@platform.test',
            'password' => 'password',
            'role' => CentralRole::SuperAdmin,
        ]);
        $this->createTenant('acme', 'acme.platform.test');

        $login = $this->post('http://platform.test/login', [
            'email' => 'admin@platform.test',
            'password' => 'password',
        ]);

        $login->assertRedirect(route('central.dashboard'));

        foreach (['admin/users', 'admin/users/create', 'admin/users/1/edit'] as $path) {
            $this->replaySession($login)
                ->get('http://acme.platform.test/'.$path)
                ->assertRedirect(route('tenant.login'));
        }

        $this->assertGuest('tenant');
    }

    public function test_the_same_numeric_id_in_another_tenant_is_left_alone(): void
    {
        $acme = $this->createTenant('acme', 'acme.platform.test', [
            'email' => 'ada@acme.test',
        ]);
        $globex = $this->createTenant('globex', 'globex.platform.test', [
            'email' => 'ada@globex.test',
        ]);

        $sharedId = $acme->run(function () {
            return User::factory()->user()->create([
                'name' => 'Shared Acme',
                'email' => 'shared@acme.test',
                'password' => 'password',
            ])->id;
        });

        $globexSharedId = $globex->run(function () {
            return User::factory()->user()->create([
                'name' => 'Shared Globex',
                'email' => 'shared@globex.test',
                'password' => 'password',
            ])->id;
        });

        $this->assertSame($sharedId, $globexSharedId);

        $onlyGlobexId = $globex->run(function () {
            return User::factory()->user()->create([
                'name' => 'Globex Only',
                'email' => 'only@globex.test',
                'password' => 'password',
            ])->id;
        });

        $this->login('acme.platform.test', 'ada@acme.test');

        $this->put('http://acme.platform.test/admin/users/'.$sharedId, [
            'name' => 'Changed In Acme',
            'email' => 'changed@acme.test',
            'role' => TenantRole::User->value,
        ])->assertRedirect('http://acme.platform.test/admin/users');

        $this->put('http://acme.platform.test/admin/users/'.$sharedId.'/password', [
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])->assertRedirect('http://acme.platform.test/admin/users/'.$sharedId.'/edit');

        $acme->run(function () use ($sharedId) {
            $user = User::query()->findOrFail($sharedId);

            $this->assertSame('Changed In Acme', $user->name);
            $this->assertSame('changed@acme.test', $user->email);
            $this->assertTrue(Hash::check('new-password', $user->password));
        });

        $globex->run(function () use ($globexSharedId) {
            $user = User::query()->findOrFail($globexSharedId);

            $this->assertSame('Shared Globex', $user->name);
            $this->assertSame('shared@globex.test', $user->email);
            $this->assertTrue($user->isUser());
            $this->assertTrue(Hash::check('password', $user->password));
        });

        $this->delete('http://acme.platform.test/admin/users/'.$sharedId)
            ->assertRedirect('http://acme.platform.test/admin/users');

        $acme->run(function () use ($sharedId) {
            $this->assertNull(User::query()->find($sharedId));
        });

        $globex->run(function () use ($globexSharedId) {
            $user = User::query()->findOrFail($globexSharedId);

            $this->assertSame('Shared Globex', $user->name);
            $this->assertSame('shared@globex.test', $user->email);
        });

        foreach (['get', 'put', 'delete'] as $method) {
            $this->{$method}('http://acme.platform.test/admin/users/'.$onlyGlobexId.($method === 'get' ? '/edit' : ''))
                ->assertNotFound();
        }

        $this->put('http://acme.platform.test/admin/users/'.$onlyGlobexId.'/password', [
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])->assertNotFound();

        $globex->run(function () use ($onlyGlobexId) {
            $user = User::query()->findOrFail($onlyGlobexId);

            $this->assertSame('Globex Only', $user->name);
            $this->assertTrue(Hash::check('password', $user->password));
        });
    }

    public function test_a_suspended_tenant_blocks_user_routes(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'email' => 'ada@acme.test',
        ]);

        $this->login('acme.platform.test', 'ada@acme.test');

        $tenant->update(['status' => TenantStatus::Suspended]);

        foreach ([
            ['get', 'admin/users'],
            ['get', 'admin/users/create'],
            ['post', 'admin/users'],
            ['get', 'admin/users/1/edit'],
            ['put', 'admin/users/1'],
            ['delete', 'admin/users/1'],
            ['put', 'admin/users/1/password'],
        ] as [$method, $path]) {
            $this->{$method}('http://acme.platform.test/'.$path)
                ->assertForbidden()
                ->assertInertia(fn (Assert $page) => $page->component('Tenant/Suspended'));
        }
    }

    private function login(string $domain, string $email, string $password = 'password'): void
    {
        $this->post('http://'.$domain.'/login', [
            'email' => $email,
            'password' => $password,
        ])->assertRedirect($this->tenantAreaHome($domain, $email));
    }
}
