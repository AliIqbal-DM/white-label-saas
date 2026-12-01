<?php

namespace Tests\Tenancy;

use App\Actions\Users\CreateUser;
use App\Actions\Users\DeleteUser;
use App\Actions\Users\SetUserPassword;
use App\Actions\Users\UpdateOwnPassword;
use App\Actions\Users\UpdateOwnProfile;
use App\Enums\TenantRole;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class UserSessionTest extends TenantTestCase
{
    public function test_an_admin_password_reset_signs_that_user_out(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'email' => 'ada@acme.test',
        ]);

        $login = $this->post('http://acme.platform.test/login', [
            'email' => 'ada@acme.test',
            'password' => 'password',
        ]);

        $login->assertRedirect(route('tenant.admin.dashboard'));

        $sessionId = $login->getCookie(config('session.cookie'))->getValue();

        $tenant->run(function () use ($sessionId) {
            $user = User::query()->where('email', 'ada@acme.test')->firstOrFail();

            $this->assertDatabaseHas('sessions', [
                'id' => $sessionId,
                'user_id' => $user->id,
            ]);

            $rememberToken = $user->remember_token;

            app(SetUserPassword::class)($user, 'new-password');

            $this->assertTrue(Hash::check('new-password', $user->refresh()->password));
            $this->assertNotSame($rememberToken, $user->remember_token);
            $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);
        });

        $this->replaySession($login)
            ->get('http://acme.platform.test/admin')
            ->assertRedirect(route('tenant.login'));

        $this->assertGuest('tenant');
    }

    public function test_changing_your_own_password_keeps_only_the_current_session(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'email' => 'ada@acme.test',
        ]);

        $first = $this->post('http://acme.platform.test/login', [
            'email' => 'ada@acme.test',
            'password' => 'password',
        ]);
        $first->assertRedirect(route('tenant.admin.dashboard'));

        $this->flushSession();
        $this->app['auth']->forgetGuards();

        $second = $this->post('http://acme.platform.test/login', [
            'email' => 'ada@acme.test',
            'password' => 'password',
        ]);
        $second->assertRedirect(route('tenant.admin.dashboard'));

        $keep = $second->getCookie(config('session.cookie'))->getValue();

        $tenant->run(function () use ($keep) {
            $user = User::query()->where('email', 'ada@acme.test')->firstOrFail();

            app(UpdateOwnPassword::class)($user, 'password', 'new-password', $keep);

            $this->assertDatabaseHas('sessions', [
                'id' => $keep,
                'user_id' => $user->id,
            ]);
            $this->assertSame(1, $user->getConnection()->table('sessions')->where('user_id', $user->id)->count());
        });

        $this->replaySession($first)
            ->get('http://acme.platform.test/admin')
            ->assertRedirect(route('tenant.login'));

        $this->replaySession($second)
            ->get('http://acme.platform.test/admin')
            ->assertOk();
    }

    public function test_deleting_a_user_signs_them_out(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        $tenant->run(function () {
            app(CreateUser::class)('Ada', 'ada@acme.test', TenantRole::User, 'password');
        });

        $login = $this->post('http://acme.platform.test/login', [
            'email' => 'ada@acme.test',
            'password' => 'password',
        ]);
        $login->assertRedirect(route('tenant.app.dashboard'));

        $sessionId = $login->getCookie(config('session.cookie'))->getValue();

        $tenant->run(function () use ($sessionId) {
            $admin = User::query()->where('email', 'admin@example.com')->firstOrFail();
            $user = User::query()->where('email', 'ada@acme.test')->firstOrFail();
            app(DeleteUser::class)($user, $admin);

            $this->assertDatabaseMissing('sessions', ['id' => $sessionId]);
        });

        $this->replaySession($login)
            ->get('http://acme.platform.test/admin')
            ->assertRedirect(route('tenant.login'));

        $this->assertGuest('tenant');
    }

    public function test_own_account_changes_require_the_current_password(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'name' => 'Ada',
            'email' => 'ada@acme.test',
        ]);

        $tenant->run(function () {
            $user = User::query()->where('email', 'ada@acme.test')->firstOrFail();
            app(CreateUser::class)('Bea', 'bea@acme.test', TenantRole::User, 'password');

            try {
                app(UpdateOwnProfile::class)($user, 'New Name', 'new@acme.test', 'wrong-password');
                $this->fail('A profile change without the current password was accepted.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('current_password', $exception->errors());
            }

            $user->refresh();
            $this->assertSame('Ada', $user->name);
            $this->assertSame('ada@acme.test', $user->email);
            $this->assertTrue($user->isAdmin());

            try {
                app(UpdateOwnPassword::class)($user, '', 'new-password', 'current-session');
                $this->fail('A password change without the current password was accepted.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('current_password', $exception->errors());
            }

            $this->assertTrue(Hash::check('password', $user->refresh()->password));

            $updated = app(UpdateOwnProfile::class)($user, 'Ada Lovelace', ' ada@acme.test ', 'password');

            $this->assertSame('Ada Lovelace', $updated->name);
            $this->assertSame('ada@acme.test', $updated->email);
            $this->assertTrue($updated->isAdmin());

            try {
                app(UpdateOwnProfile::class)($user, 'Ada', 'bea@acme.test', 'password');
                $this->fail('Another user\'s email was accepted.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('email', $exception->errors());
            }

            app(UpdateOwnPassword::class)($user, 'password', 'new-password', 'current-session');

            $this->assertTrue(Hash::check('new-password', $user->refresh()->password));
            $this->assertTrue($user->isAdmin());
        });
    }
}
