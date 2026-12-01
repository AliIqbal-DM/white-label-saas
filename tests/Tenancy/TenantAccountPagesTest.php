<?php

namespace Tests\Tenancy;

use App\Enums\CentralRole;
use App\Enums\TenantStatus;
use App\Models\CentralAdmin;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

class TenantAccountPagesTest extends TenantTestCase
{
    public function test_a_signed_in_user_can_update_their_profile(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'email' => 'ada@acme.test',
        ]);

        $tenant->run(function () {
            User::factory()->user()->create([
                'name' => 'Bea',
                'email' => 'bea@acme.test',
                'password' => 'password',
            ]);
        });

        $this->login('acme.platform.test', 'bea@acme.test');

        $this->get('http://acme.platform.test/app/account')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tenant/Account/Edit')
                ->where('user.name', 'Bea')
                ->where('user.email', 'bea@acme.test')
                ->where('auth.abilities.users', false));

        $this->put('http://acme.platform.test/app/account/profile', [
            'name' => '  Bea Lovelace  ',
            'email' => '  Bea.Lovelace@Acme.test  ',
            'current_password' => 'password',
        ])->assertRedirect('http://acme.platform.test/app/account')
            ->assertSessionHas('success', 'Profile updated.');

        $tenant->run(function () {
            $bea = User::query()->where('email', 'bea.lovelace@acme.test')->firstOrFail();

            $this->assertSame('Bea Lovelace', $bea->name);
            $this->assertTrue($bea->isUser());
        });

        $this->followingRedirects()
            ->from('http://acme.platform.test/app/account')
            ->put('http://acme.platform.test/app/account/profile', [
                'name' => 'Wrong Password',
                'email' => 'bea.lovelace@acme.test',
                'current_password' => 'nope',
            ])
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tenant/Account/Edit')
                ->where('errors.current_password', 'The password is incorrect.')
                ->where('user.name', 'Bea Lovelace'));

        $this->followingRedirects()
            ->from('http://acme.platform.test/app/account')
            ->put('http://acme.platform.test/app/account/profile', [
                'name' => 'Taken',
                'email' => 'ada@acme.test',
                'current_password' => 'password',
            ])
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tenant/Account/Edit')
                ->where('errors.email', 'The email has already been taken.')
                ->where('user.email', 'bea.lovelace@acme.test'));
    }

    public function test_a_tenant_user_cannot_change_their_own_role(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        $tenant->run(function () {
            User::factory()->user()->create([
                'name' => 'Bea',
                'email' => 'bea@acme.test',
                'password' => 'password',
            ]);
        });

        $this->login('acme.platform.test', 'bea@acme.test');

        $this->from('http://acme.platform.test/app/account')
            ->put('http://acme.platform.test/app/account/profile', [
                'name' => 'Promoted',
                'email' => 'bea@acme.test',
                'current_password' => 'password',
                'role' => 'admin',
            ])
            ->assertSessionHasErrors('role');

        $this->from('http://acme.platform.test/app/account')
            ->put('http://acme.platform.test/app/account/password', [
                'current_password' => 'password',
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
                'role' => 'admin',
            ])
            ->assertSessionHasErrors('role');

        $tenant->run(function () {
            $bea = User::query()->where('email', 'bea@acme.test')->firstOrFail();

            $this->assertSame('Bea', $bea->name);
            $this->assertTrue($bea->isUser());
            $this->assertTrue(Hash::check('password', $bea->password));
        });
    }

    public function test_an_admins_password_change_keeps_this_session(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'email' => 'ada@acme.test',
        ]);

        $adminId = $tenant->run(fn () => User::query()->where('email', 'ada@acme.test')->firstOrFail()->id);

        $other = $this->post('http://acme.platform.test/login', [
            'email' => 'ada@acme.test',
            'password' => 'password',
        ]);
        $other->assertRedirect(route('tenant.admin.dashboard'));

        $this->flushSession();
        $this->app['auth']->forgetGuards();

        $current = $this->post('http://acme.platform.test/login', [
            'email' => 'ada@acme.test',
            'password' => 'password',
        ]);
        $current->assertRedirect(route('tenant.admin.dashboard'));

        $keep = $current->getCookie(config('session.cookie'))->getValue();
        $drop = $other->getCookie(config('session.cookie'))->getValue();

        // replaySession drops the in-memory session so this request uses the
        // browser cookie. A leftover test session would make getId() a new id
        // and the action would sign this browser out.
        $this->replaySession($current)
            ->put('http://acme.platform.test/admin/account/password', [
                'current_password' => 'wrong-password',
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ])
            ->assertSessionHasErrors('current_password');

        $this->replaySession($current)
            ->put('http://acme.platform.test/admin/account/password', [
                'current_password' => 'password',
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ])
            ->assertRedirect('http://acme.platform.test/admin/account')
            ->assertSessionHas('success', 'Password updated.');

        $this->replaySession($current)
            ->get('http://acme.platform.test/admin')
            ->assertOk();

        $tenant->run(function () use ($adminId, $keep, $drop) {
            $admin = User::query()->findOrFail($adminId);

            $this->assertTrue(Hash::check('new-password', $admin->password));
            $this->assertDatabaseHas('sessions', [
                'id' => $keep,
                'user_id' => $adminId,
            ]);
            $this->assertDatabaseMissing('sessions', ['id' => $drop]);
        });

        $this->replaySession($other)
            ->get('http://acme.platform.test/admin')
            ->assertRedirect(route('tenant.login'));

        $this->replaySession($current)
            ->put('http://acme.platform.test/admin/users/'.$adminId.'/password', [
                'password' => 'stolen-password',
                'password_confirmation' => 'stolen-password',
            ])
            ->assertForbidden();

        $tenant->run(function () use ($adminId) {
            $admin = User::query()->findOrFail($adminId);

            $this->assertTrue(Hash::check('new-password', $admin->password));
            $this->assertFalse(Hash::check('stolen-password', $admin->password));
        });

        $this->replaySession($current)
            ->get('http://acme.platform.test/admin')
            ->assertOk();
    }

    public function test_guests_are_redirected_to_tenant_login(): void
    {
        $this->createTenant('acme', 'acme.platform.test');

        foreach ([
            ['get', 'admin/account'],
            ['put', 'admin/account/profile'],
            ['put', 'admin/account/password'],
        ] as [$method, $path]) {
            $this->{$method}('http://acme.platform.test/'.$path)
                ->assertRedirect(route('tenant.login'));
        }

        $this->assertGuest('tenant');
    }

    public function test_a_central_admin_session_is_a_guest_on_account_routes(): void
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

        $this->replaySession($login)
            ->get('http://acme.platform.test/admin/account')
            ->assertRedirect(route('tenant.login'));

        $this->replaySession($login)
            ->put('http://acme.platform.test/admin/account/profile')
            ->assertRedirect(route('tenant.login'));

        $this->replaySession($login)
            ->put('http://acme.platform.test/admin/account/password')
            ->assertRedirect(route('tenant.login'));

        $this->assertGuest('tenant');
    }

    public function test_a_suspended_tenant_blocks_account_routes(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'email' => 'ada@acme.test',
        ]);

        $this->login('acme.platform.test', 'ada@acme.test');
        $tenant->update(['status' => TenantStatus::Suspended]);

        foreach ([
            ['get', 'admin/account'],
            ['put', 'admin/account/profile'],
            ['put', 'admin/account/password'],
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
