<?php

namespace Tests\Tenancy;

use App\Actions\Impersonation\StartCentralImpersonation;
use App\Actions\Tenants\AddDomain;
use App\Enums\CentralRole;
use App\Enums\TenantRole;
use App\Enums\TenantStatus;
use App\Events\ImpersonationEnded;
use App\Events\ImpersonationStarted;
use App\Models\CentralAdmin;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Stancl\Tenancy\Database\Models\ImpersonationToken;
use Stancl\Tenancy\Features\UserImpersonation;

class CentralImpersonationTest extends TenantTestCase
{
    public function test_a_central_admin_loads_while_a_tenant_is_initialized(): void
    {
        $admin = CentralAdmin::factory()->create([
            'name' => 'Ada Central',
            'email' => 'ada@platform.test',
            'password' => 'password',
        ]);
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        $loaded = $tenant->run(fn () => CentralAdmin::query()->find($admin->id));

        $this->assertNotNull($loaded);
        $this->assertSame('Ada Central', $loaded->name);
        $this->assertSame(
            config('tenancy.database.central_connection'),
            $loaded->getConnectionName(),
        );

        if (tenancy()->initialized) {
            tenancy()->end();
        }

        $this->post('http://platform.test/login', [
            'email' => 'ada@platform.test',
            'password' => 'password',
        ])->assertRedirect(route('central.dashboard'));

        $this->assertAuthenticatedAs($admin, 'central');
        $this->assertSame(60, UserImpersonation::$ttl);
    }

    public function test_super_admins_and_support_can_start_an_impersonation(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'email' => 'ada@acme.test',
        ]);
        app(AddDomain::class)($tenant, 'acme.example.com', false);
        $userId = $this->userId($tenant, 'ada@acme.test');

        foreach ([CentralRole::SuperAdmin, CentralRole::Support] as $role) {
            $admin = $this->admin($role, 'Ada '.$role->value);

            $this->actingAs($admin, 'central')
                ->get(route('central.tenants.users.impersonate', [$tenant, $userId]))
                ->assertMethodNotAllowed();

            $url = $this->start($admin, $tenant, $userId);
            $scheme = parse_url((string) config('app.url'), PHP_URL_SCHEME);

            $this->assertStringStartsWith($scheme.'://acme.platform.test/impersonate/', $url);
            $this->assertStringNotContainsString('acme.example.com', $url);

            $this->assertDatabaseHas('tenant_user_impersonation_tokens', [
                'token' => basename((string) parse_url($url, PHP_URL_PATH)),
                'tenant_id' => 'acme',
                'user_id' => (string) $userId,
                'auth_guard' => 'tenant',
                'redirect_url' => '/',
                'impersonator_type' => 'central_admin',
                'impersonator_id' => $admin->id,
            ], $this->centralConnection());
        }
    }

    public function test_guests_cannot_start_an_impersonation(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');
        $userId = $this->userId($tenant, 'admin@example.com');

        $this->post(route('central.tenants.users.impersonate', [$tenant, $userId]))
            ->assertRedirect(route('central.login'));

        $this->assertDatabaseCount('tenant_user_impersonation_tokens', 0, $this->centralConnection());
    }

    public function test_a_suspended_tenant_is_refused(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');
        $tenant->update(['status' => TenantStatus::Suspended]);
        $userId = $this->userId($tenant, 'admin@example.com');

        $this->actingAs($this->admin(CentralRole::SuperAdmin), 'central')
            ->from(route('central.tenants.show', $tenant))
            ->post(route('central.tenants.users.impersonate', [$tenant, $userId]))
            ->assertRedirect(route('central.tenants.show', $tenant))
            ->assertSessionHas('error', 'Reactivate this tenant first.');

        $this->assertDatabaseCount('tenant_user_impersonation_tokens', 0, $this->centralConnection());
    }

    public function test_a_user_missing_from_that_tenant_is_refused(): void
    {
        $acme = $this->createTenant('acme', 'acme.platform.test');
        $globex = $this->createTenant('globex', 'globex.platform.test');
        $globexOnly = $globex->run(function () {
            return User::factory()->create([
                'name' => 'Globex Only',
                'email' => 'only@globex.test',
            ])->id;
        });

        $admin = $this->admin(CentralRole::Support);

        foreach ([$globexOnly, 99999] as $userId) {
            $this->assertNull($acme->run(fn () => User::query()->find($userId)));

            $this->actingAs($admin, 'central')
                ->from(route('central.tenants.show', $acme))
                ->post(route('central.tenants.users.impersonate', [$acme, $userId]))
                ->assertRedirect(route('central.tenants.show', $acme))
                ->assertSessionHas('error', 'That user does not exist.');
        }

        $this->assertDatabaseCount('tenant_user_impersonation_tokens', 0, $this->centralConnection());
    }

    public function test_the_tenant_page_lists_users_without_password_hashes(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'name' => 'Zoe',
            'email' => 'zoe@acme.test',
        ]);

        $tenant->run(function () {
            User::factory()->admin()->create([
                'name' => 'Bea',
                'email' => 'bea@acme.test',
            ]);
            User::factory()->user()->create([
                'name' => 'Amy',
                'email' => 'amy@acme.test',
            ]);
        });

        $hashes = $tenant->run(fn () => User::query()->pluck('password')->all());

        $response = $this->actingAs($this->admin(CentralRole::Support), 'central')
            ->get(route('central.tenants.show', $tenant));

        $response->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Central/Tenants/Show')
                ->has('users', 3)
                ->where('users.0.name', 'Bea')
                ->where('users.0.role', 'admin')
                ->where('users.1.name', 'Zoe')
                ->where('users.1.role', 'admin')
                ->where('users.2.name', 'Amy')
                ->where('users.2.role', 'user')
                ->missing('users.0.password')
                ->where('userSearch', ''));

        $content = $response->getContent();

        foreach ($hashes as $hash) {
            $this->assertIsString($hash);
            $this->assertStringNotContainsString($hash, $content);
        }

        $this->actingAs($this->admin(CentralRole::SuperAdmin), 'central')
            ->get(route('central.tenants.show', ['tenant' => $tenant, 'search' => 'AMY']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('users', 1)
                ->where('users.0.email', 'amy@acme.test')
                ->where('userSearch', 'AMY'));
    }

    public function test_the_user_list_stops_at_twenty_five(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'name' => 'Admin',
            'email' => 'admin@acme.test',
        ]);

        $tenant->run(function () {
            foreach (range(1, 25) as $number) {
                User::factory()->user()->create([
                    'name' => sprintf('User %02d', $number),
                    'email' => sprintf('user%02d@acme.test', $number),
                ]);
            }
        });

        $this->actingAs($this->admin(CentralRole::Support), 'central')
            ->get(route('central.tenants.show', $tenant))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('users', 25)
                ->where('users.0.name', 'Admin')
                ->where('users.24.name', 'User 24')
                ->where('users', function ($users) {
                    $names = collect($users)->pluck('name');

                    return $names->doesntContain('User 25');
                }));
    }

    public function test_a_token_logs_in_that_user_once_and_rotates_the_session(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'name' => 'Ada',
            'email' => 'ada@acme.test',
        ]);
        $beaId = $tenant->run(function () {
            return User::factory()->user()->create([
                'name' => 'Bea',
                'email' => 'bea@acme.test',
                'password' => 'password',
            ])->id;
        });
        $admin = $this->admin(CentralRole::SuperAdmin, 'Ada Central');
        $url = $this->start($admin, $tenant, $beaId);

        $guest = $this->get('http://acme.platform.test/login');
        $before = $guest->getCookie(config('session.cookie'))->getValue();

        Event::fake([ImpersonationStarted::class]);

        $redeem = $this->replaySession($guest)->get($url);

        $redeem->assertRedirect('http://acme.platform.test');
        $this->assertStringContainsString('no-store', (string) $redeem->headers->get('Cache-Control'));
        $redeem->assertHeader('Referrer-Policy', 'no-referrer');

        $after = $redeem->getCookie(config('session.cookie'))->getValue();
        $this->assertNotSame($before, $after);

        $tenant->run(function () use ($before, $after) {
            $this->assertDatabaseMissing('sessions', ['id' => $before]);
            $this->assertDatabaseHas('sessions', ['id' => $after]);
        });

        $session = $this->impersonation($tenant, $redeem);

        $this->assertSame([
            'impersonator_type' => 'central_admin',
            'impersonator_id' => $admin->id,
            'impersonator_name' => 'Ada Central',
            'impersonator_email' => $admin->email,
            'target_user_id' => (string) $beaId,
            'context' => 'central',
        ], collect($session)->except(['started_at', 'audit_log_id'])->all());
        $this->assertNotSame('', $session['started_at']);

        Event::assertDispatched(ImpersonationStarted::class, function (ImpersonationStarted $event) use ($admin, $beaId, $session) {
            return $event->tenantId === 'acme'
                && $event->targetUserId === (string) $beaId
                && $event->impersonatorType === 'central_admin'
                && $event->impersonatorId === $admin->id
                && $event->context === 'central'
                && $event->startedAt === $session['started_at'];
        });

        $this->replaySession($redeem)
            ->get('http://acme.platform.test/app')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.email', 'bea@acme.test')
                ->where('auth.user.name', 'Bea'));

        $this->defaultCookies = [];
        $this->unencryptedCookies = [];
        $this->discardSession();

        $this->get($url)->assertNotFound();
        $this->assertGuest('tenant');
        $this->assertDatabaseCount('tenant_user_impersonation_tokens', 0, $this->centralConnection());
    }

    public function test_an_expired_token_is_refused(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');
        $userId = $this->userId($tenant, 'admin@example.com');
        $url = $this->start($this->admin(CentralRole::Support), $tenant, $userId);
        $token = basename((string) parse_url($url, PHP_URL_PATH));

        ImpersonationToken::query()->whereKey($token)->update([
            'created_at' => now()->subSeconds(61),
        ]);

        $this->get($url)->assertForbidden();
        $this->assertGuest('tenant');
    }

    public function test_a_token_on_another_tenants_domain_logs_nobody_in(): void
    {
        $acme = $this->createTenant('acme', 'acme.platform.test', [
            'email' => 'ada@acme.test',
        ]);
        $this->createTenant('globex', 'globex.platform.test', [
            'email' => 'gus@globex.test',
        ]);
        $userId = $this->userId($acme, 'ada@acme.test');
        $url = $this->start($this->admin(CentralRole::SuperAdmin), $acme, $userId);
        $token = basename((string) parse_url($url, PHP_URL_PATH));
        $globexUrl = str_replace('acme.platform.test', 'globex.platform.test', $url);

        $this->get($globexUrl)->assertForbidden();
        $this->assertGuest('tenant');
        $this->assertDatabaseHas('tenant_user_impersonation_tokens', ['token' => $token], $this->centralConnection());

        $this->get('http://globex.platform.test/admin')
            ->assertRedirect(route('tenant.login'));
    }

    public function test_an_impersonated_session_is_a_guest_on_another_tenant(): void
    {
        $acme = $this->createTenant('acme', 'acme.platform.test', [
            'email' => 'ada@acme.test',
        ]);
        $this->createTenant('globex', 'globex.platform.test');
        $userId = $this->userId($acme, 'ada@acme.test');
        $redeem = $this->redeem($this->admin(CentralRole::Support), $acme, $userId);

        $sessionId = $redeem->getCookie(config('session.cookie'))->getValue();

        $acme->run(function () use ($sessionId) {
            $this->assertDatabaseHas('sessions', ['id' => $sessionId]);
        });
        $this->assertDatabaseMissing('sessions', ['id' => $sessionId], $this->centralConnection());

        $this->replaySession($redeem)
            ->get('http://globex.platform.test/admin')
            ->assertRedirect(route('tenant.login'));

        $this->assertGuest('tenant');
    }

    public function test_the_central_session_is_unaffected(): void
    {
        $admin = CentralAdmin::factory()->create([
            'name' => 'Ada Central',
            'email' => 'ada@platform.test',
            'password' => 'password',
            'role' => CentralRole::SuperAdmin,
        ]);
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'email' => 'ada@acme.test',
        ]);

        $login = $this->post('http://platform.test/login', [
            'email' => 'ada@platform.test',
            'password' => 'password',
        ]);
        $login->assertRedirect(route('central.dashboard'));
        $centralId = $login->getCookie(config('session.cookie'))->getValue();

        $this->discardSession();

        $userId = $this->userId($tenant, 'ada@acme.test');
        $this->redeem($admin, $tenant, $userId);

        $this->assertDatabaseHas('sessions', ['id' => $centralId], $this->centralConnection());

        if (tenancy()->initialized) {
            tenancy()->end();
        }

        $this->discardSession();

        $this->replaySession($login)
            ->get('http://platform.test/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.email', 'ada@platform.test'));

        $this->assertAuthenticatedAs($admin, 'central');
    }

    public function test_a_second_impersonation_is_refused_without_consuming_the_token(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'name' => 'Ada',
            'email' => 'ada@acme.test',
        ]);
        $beaId = $tenant->run(function () {
            return User::factory()->user()->create([
                'name' => 'Bea',
                'email' => 'bea@acme.test',
            ])->id;
        });
        $admin = $this->admin(CentralRole::SuperAdmin);
        $adaId = $this->userId($tenant, 'ada@acme.test');
        $redeem = $this->redeem($admin, $tenant, $adaId);

        $second = app(StartCentralImpersonation::class)($admin, $tenant, (string) $beaId);
        $secondToken = basename((string) parse_url($second, PHP_URL_PATH));

        $this->replaySession($redeem)
            ->get($second)
            ->assertForbidden()
            ->assertSee('Stop the current impersonation first.', false);

        $this->assertDatabaseHas('tenant_user_impersonation_tokens', [
            'token' => $secondToken,
            'user_id' => (string) $beaId,
        ], $this->centralConnection());

        $this->replaySession($redeem)
            ->get('http://acme.platform.test/admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('auth.user.email', 'ada@acme.test'));
    }

    public function test_stop_logs_out_and_returns_to_the_central_tenant(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'email' => 'ada@acme.test',
        ]);
        $admin = $this->admin(CentralRole::Support, 'Sam Support');
        $userId = $this->userId($tenant, 'ada@acme.test');
        $redeem = $this->redeem($admin, $tenant, $userId);

        Event::fake([ImpersonationEnded::class]);

        $stop = $this->replaySession($redeem)
            ->post('http://acme.platform.test/impersonation/stop');

        $stop->assertRedirect(central_url('/tenants/acme'));
        $this->assertStringNotContainsString('acme.platform.test', (string) $stop->headers->get('Location'));

        $again = $this->redeem($admin, $tenant, $userId);
        $inertia = $this->replaySession($again)->post(
            'http://acme.platform.test/impersonation/stop',
            [],
            ['X-Inertia' => 'true'],
        );
        $inertia->assertStatus(409);
        $this->assertSame(central_url('/tenants/acme'), $inertia->headers->get('X-Inertia-Location'));
        $stop->assertSessionMissing('impersonation');

        Event::assertDispatched(ImpersonationEnded::class, function (ImpersonationEnded $event) use ($admin, $userId) {
            return $event->tenantId === 'acme'
                && $event->targetUserId === (string) $userId
                && $event->impersonatorType === 'central_admin'
                && $event->impersonatorId === $admin->id
                && $event->context === 'central'
                && $event->startedAt !== ''
                && $event->endedAt !== '';
        });

        $this->replaySession($stop)
            ->get('http://acme.platform.test/admin')
            ->assertRedirect(route('tenant.login'));

        $this->assertGuest('tenant');
    }

    public function test_stop_works_after_the_tenant_is_suspended(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'email' => 'ada@acme.test',
        ]);
        $redeem = $this->redeem(
            $this->admin(CentralRole::SuperAdmin),
            $tenant,
            $this->userId($tenant, 'ada@acme.test'),
        );

        $tenant->update(['status' => TenantStatus::Suspended]);

        Event::fake([ImpersonationEnded::class]);

        $this->replaySession($redeem)
            ->post('http://acme.platform.test/impersonation/stop')
            ->assertRedirect(central_url('/tenants/acme'));

        Event::assertDispatched(ImpersonationEnded::class);
        $this->assertGuest('tenant');
    }

    public function test_stop_redirects_to_the_dashboard_when_not_impersonating(): void
    {
        $this->createTenant('acme', 'acme.platform.test', [
            'email' => 'ada@acme.test',
        ]);

        $this->post('http://acme.platform.test/impersonation/stop')
            ->assertRedirect('http://acme.platform.test');

        $this->post('http://acme.platform.test/login', [
            'email' => 'ada@acme.test',
            'password' => 'password',
        ])->assertRedirect(route('tenant.admin.dashboard'));

        $this->post('http://acme.platform.test/impersonation/stop')
            ->assertRedirect('http://acme.platform.test');

        $this->get('http://acme.platform.test/admin')->assertOk();
    }

    public function test_password_and_email_changes_are_blocked_while_impersonating(): void
    {
        [$tenant, $ids] = $this->adminAndUser();
        $redeem = $this->redeem($this->admin(CentralRole::SuperAdmin), $tenant, $ids['admin']);

        $this->replaySession($redeem)
            ->put('http://acme.platform.test/admin/account/password', [
                'current_password' => 'password',
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ])
            ->assertForbidden()
            ->assertSessionHas('error', 'You cannot change a password while impersonating.');

        $this->replaySession($redeem)
            ->put('http://acme.platform.test/admin/users/'.$ids['bea'].'/password', [
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ])
            ->assertForbidden()
            ->assertSessionHas('error', 'You cannot change a password while impersonating.');

        $this->replaySession($redeem)
            ->put('http://acme.platform.test/admin/account/profile', [
                'name' => 'Ada',
                'email' => 'ada.changed@acme.test',
                'current_password' => 'password',
            ])
            ->assertForbidden()
            ->assertSessionHas('error', 'You cannot change an email address while impersonating.');

        $this->replaySession($redeem)
            ->put('http://acme.platform.test/admin/users/'.$ids['bea'], [
                'name' => 'Bea',
                'email' => 'bea.changed@acme.test',
                'role' => 'user',
            ])
            ->assertForbidden()
            ->assertSessionHas('error', 'You cannot change an email address while impersonating.');

        $tenant->run(function () use ($ids) {
            $admin = User::query()->findOrFail($ids['admin']);
            $bea = User::query()->findOrFail($ids['bea']);

            $this->assertSame('ada@acme.test', $admin->email);
            $this->assertSame('bea@acme.test', $bea->email);
            $this->assertTrue(Hash::check('password', $admin->password));
            $this->assertTrue(Hash::check('password', $bea->password));
        });
    }

    public function test_name_and_role_changes_are_allowed_while_impersonating(): void
    {
        [$tenant, $ids] = $this->adminAndUser();
        $redeem = $this->redeem($this->admin(CentralRole::SuperAdmin), $tenant, $ids['admin']);

        // Redeem resolved the redirector with an earlier session store.
        $this->app->forgetInstance('redirect');

        $this->replaySession($redeem)
            ->put('http://acme.platform.test/admin/account/profile', [
                'name' => 'Ada Lovelace',
                'email' => 'ada@acme.test',
                'current_password' => 'password',
            ])
            ->assertRedirect('http://acme.platform.test/admin/account')
            ->assertSessionHas('success', 'Profile updated.');

        $this->replaySession($redeem)
            ->put('http://acme.platform.test/admin/users/'.$ids['bea'], [
                'name' => 'Bea Admin',
                'email' => 'bea@acme.test',
                'role' => TenantRole::Admin->value,
            ])
            ->assertRedirect('http://acme.platform.test/admin/users')
            ->assertSessionHas('success', 'User updated.');

        $tenant->run(function () use ($ids) {
            $admin = User::query()->findOrFail($ids['admin']);
            $bea = User::query()->findOrFail($ids['bea']);

            $this->assertSame('Ada Lovelace', $admin->name);
            $this->assertSame('ada@acme.test', $admin->email);
            $this->assertSame('Bea Admin', $bea->name);
            $this->assertTrue($bea->isAdmin());
        });
    }

    public function test_password_and_email_changes_work_when_not_impersonating(): void
    {
        [$tenant, $ids] = $this->adminAndUser();

        $this->post('http://acme.platform.test/login', [
            'email' => 'ada@acme.test',
            'password' => 'password',
        ])->assertRedirect(route('tenant.admin.dashboard'));

        $this->put('http://acme.platform.test/admin/account/profile', [
            'name' => 'Ada',
            'email' => 'ada.real@acme.test',
            'current_password' => 'password',
        ])->assertRedirect('http://acme.platform.test/admin/account')
            ->assertSessionHas('success', 'Profile updated.');

        $this->put('http://acme.platform.test/admin/account/password', [
            'current_password' => 'password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])->assertRedirect('http://acme.platform.test/admin/account')
            ->assertSessionHas('success', 'Password updated.');

        $this->put('http://acme.platform.test/admin/users/'.$ids['bea'], [
            'name' => 'Bea',
            'email' => 'bea.real@acme.test',
            'role' => 'user',
        ])->assertRedirect('http://acme.platform.test/admin/users');

        $this->put('http://acme.platform.test/admin/users/'.$ids['bea'].'/password', [
            'password' => 'bea-password',
            'password_confirmation' => 'bea-password',
        ])->assertRedirect('http://acme.platform.test/admin/users/'.$ids['bea'].'/edit');

        $tenant->run(function () use ($ids) {
            $admin = User::query()->findOrFail($ids['admin']);
            $bea = User::query()->findOrFail($ids['bea']);

            $this->assertSame('ada.real@acme.test', $admin->email);
            $this->assertTrue(Hash::check('new-password', $admin->password));
            $this->assertSame('bea.real@acme.test', $bea->email);
            $this->assertTrue(Hash::check('bea-password', $bea->password));
        });
    }

    public function test_prune_deletes_tokens_older_than_five_minutes(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        $stale = ImpersonationToken::query()->create([
            'tenant_id' => $tenant->id,
            'user_id' => '1',
            'redirect_url' => '/dashboard',
            'auth_guard' => 'tenant',
            'created_at' => now()->subMinutes(6),
        ]);
        $fresh = ImpersonationToken::query()->create([
            'tenant_id' => $tenant->id,
            'user_id' => '1',
            'redirect_url' => '/dashboard',
            'auth_guard' => 'tenant',
            'created_at' => now()->subMinute(),
        ]);

        $this->artisan('impersonation:prune')
            ->expectsOutput('Deleted 1 impersonation tokens.')
            ->assertSuccessful();

        $this->assertDatabaseMissing('tenant_user_impersonation_tokens', ['token' => $stale->token]);
        $this->assertDatabaseHas('tenant_user_impersonation_tokens', ['token' => $fresh->token]);
    }

    public function test_prune_runs_every_ten_minutes(): void
    {
        $this->app->make(Kernel::class);

        $event = collect(app(Schedule::class)->events())
            ->first(fn ($event) => str_contains((string) $event->command, 'impersonation:prune'));

        $this->assertNotNull($event);
        $this->assertSame('*/10 * * * *', $event->expression);
    }

    public function test_logging_out_while_impersonating_ends_it_once(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'email' => 'ada@acme.test',
        ]);
        $admin = $this->admin(CentralRole::Support, 'Sam Support');
        $userId = $this->userId($tenant, 'ada@acme.test');
        $redeem = $this->redeem($admin, $tenant, $userId);

        Event::fake([ImpersonationEnded::class]);

        $logout = $this->replaySession($redeem)
            ->post('http://acme.platform.test/logout');

        $logout->assertRedirect(central_url('/tenants/acme'));
        $logout->assertSessionMissing('impersonation');
        Event::assertDispatchedTimes(ImpersonationEnded::class, 1);

        $this->replaySession($logout)
            ->get('http://acme.platform.test/admin')
            ->assertRedirect(route('tenant.login'));

        $this->assertGuest('tenant');
    }

    public function test_a_normal_logout_fires_nothing(): void
    {
        $this->createTenant('acme', 'acme.platform.test', [
            'email' => 'ada@acme.test',
        ]);

        $this->post('http://acme.platform.test/login', [
            'email' => 'ada@acme.test',
            'password' => 'password',
        ])->assertRedirect(route('tenant.admin.dashboard'));

        Event::fake([ImpersonationEnded::class]);

        $this->post('http://acme.platform.test/logout')
            ->assertRedirect(route('tenant.login'));

        Event::assertNotDispatched(ImpersonationEnded::class);
        $this->assertGuest('tenant');
    }

    public function test_the_banner_prop_is_present_only_while_impersonating(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'name' => 'Ada Lovelace',
            'email' => 'ada@acme.test',
        ]);

        $this->post('http://acme.platform.test/login', [
            'email' => 'ada@acme.test',
            'password' => 'password',
        ]);

        $this->get('http://acme.platform.test/admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('impersonation', null));

        $this->discardSession();

        $redeem = $this->redeem(
            $this->admin(CentralRole::Support, 'Sam Support'),
            $tenant,
            $this->userId($tenant, 'ada@acme.test'),
        );

        $this->replaySession($redeem)
            ->get('http://acme.platform.test/admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('impersonation.name', 'Ada Lovelace')
                ->where('impersonation.role', 'admin')
                ->where('impersonation.impersonator', 'Sam Support'));
    }

    public function test_account_and_user_pages_carry_impersonation_for_the_notices(): void
    {
        [$tenant, $ids] = $this->adminAndUser();
        $redeem = $this->redeem(
            $this->admin(CentralRole::SuperAdmin, 'Sam Support'),
            $tenant,
            $ids['admin'],
        );

        $this->replaySession($redeem)
            ->get('http://acme.platform.test/admin/account')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tenant/Account/Edit')
                ->where('impersonation.name', 'Ada')
                ->where('impersonation.impersonator', 'Sam Support'));

        $this->replaySession($redeem)
            ->get('http://acme.platform.test/admin/users/'.$ids['bea'].'/edit')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tenant/Users/Edit')
                ->where('impersonation.name', 'Ada')
                ->where('impersonation.role', 'admin'));
    }

    public function test_support_can_impersonate_an_active_tenant_from_its_page(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'name' => 'Ada',
            'email' => 'ada@acme.test',
        ]);

        $this->actingAs($this->admin(CentralRole::Support), 'central')
            ->get(route('central.tenants.show', $tenant))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Central/Tenants/Show')
                ->where('abilities.impersonate', true)
                ->where('tenant.status', 'active')
                ->has('users', 1)
                ->where('users.0.name', 'Ada')
                ->where('users.0.email', 'ada@acme.test')
                ->where('users.0.role', 'admin')
                ->where('userSearch', ''));

        $this->actingAs($this->admin(CentralRole::SuperAdmin), 'central')
            ->get(route('central.tenants.show', $tenant))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('abilities.impersonate', true));
    }

    public function test_a_suspended_tenant_page_lists_users_but_not_as_active(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'name' => 'Ada',
            'email' => 'ada@acme.test',
        ]);
        $tenant->update(['status' => TenantStatus::Suspended]);

        $this->actingAs($this->admin(CentralRole::Support), 'central')
            ->get(route('central.tenants.show', $tenant))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('abilities.impersonate', true)
                ->where('tenant.status', 'suspended')
                ->has('users', 1)
                ->where('users.0.email', 'ada@acme.test'));
    }

    public function test_a_central_admin_enters_the_tenant_and_stops_back_on_its_page(): void
    {
        $admin = CentralAdmin::factory()->create([
            'name' => 'Sam Support',
            'email' => 'sam@platform.test',
            'password' => 'password',
            'role' => CentralRole::Support,
        ]);
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'name' => 'Ada Lovelace',
            'email' => 'ada@acme.test',
        ]);

        $login = $this->post('http://platform.test/login', [
            'email' => 'sam@platform.test',
            'password' => 'password',
        ]);
        $login->assertRedirect(route('central.dashboard'));

        $this->discardSession();

        $started = $this->replaySession($login)->post(
            route('central.tenants.users.impersonate', [
                'tenant' => $tenant,
                'user' => $this->userId($tenant, 'ada@acme.test'),
            ]),
            [],
            ['X-Inertia' => 'true'],
        );

        $started->assertStatus(409);
        $url = (string) $started->headers->get('X-Inertia-Location');
        $this->assertStringStartsWith('http://acme.platform.test/impersonate/', $url);

        $this->discardSession();

        $redeem = $this->get($url);
        $redeem->assertRedirect('http://acme.platform.test');

        $this->replaySession($redeem)
            ->get('http://acme.platform.test/admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tenant/Admin/Dashboard')
                ->where('auth.user.email', 'ada@acme.test')
                ->where('impersonation.name', 'Ada Lovelace')
                ->where('impersonation.role', 'admin')
                ->where('impersonation.impersonator', 'Sam Support'));

        $stop = $this->replaySession($redeem)
            ->post('http://acme.platform.test/impersonation/stop');

        $stop->assertRedirect(central_url('/tenants/acme'));

        if (tenancy()->initialized) {
            tenancy()->end();
        }

        $this->discardSession();

        $this->replaySession($login)
            ->get(central_url('/tenants/acme'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Central/Tenants/Show')
                ->where('tenant.id', 'acme')
                ->where('tenant.name', 'acme'));

        $this->discardSession();

        $this->replaySession($stop)
            ->get('http://acme.platform.test/admin')
            ->assertRedirect(route('tenant.login'));
    }

    private function admin(CentralRole $role, string $name = 'Central Admin'): CentralAdmin
    {
        return CentralAdmin::factory()->create([
            'name' => $name,
            'role' => $role,
        ]);
    }

    private function userId(Tenant $tenant, string $email): int
    {
        return (int) $tenant->run(fn () => User::query()->where('email', $email)->value('id'));
    }

    /**
     * @return array{0: Tenant, 1: array{admin: int, bea: int}}
     */
    private function adminAndUser(): array
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'name' => 'Ada',
            'email' => 'ada@acme.test',
            'password' => 'password',
        ]);

        $ids = $tenant->run(function () {
            $bea = User::factory()->user()->create([
                'name' => 'Bea',
                'email' => 'bea@acme.test',
                'password' => 'password',
            ]);

            return [
                'admin' => (int) User::query()->where('email', 'ada@acme.test')->value('id'),
                'bea' => (int) $bea->id,
            ];
        });

        return [$tenant, $ids];
    }

    private function start(CentralAdmin $admin, Tenant $tenant, int $userId): string
    {
        $response = $this->actingAs($admin, 'central')->post(
            route('central.tenants.users.impersonate', ['tenant' => $tenant, 'user' => $userId]),
            [],
            ['X-Inertia' => 'true'],
        );

        $response->assertStatus(409);

        $url = (string) $response->headers->get('X-Inertia-Location');
        $this->assertNotSame('', $url);

        $this->discardSession();

        return $url;
    }

    /**
     * A central request resolves the session handler on the platform
     * database. Drop it so the next tenant request builds a handler
     * after tenancy is initialized, which is what a real browser does.
     */
    private function discardSession(): void
    {
        $this->app['auth']->forgetGuards();

        if ($this->app->resolved('session')) {
            $this->app->make('session')->forgetDrivers();
        }

        $this->app->forgetInstance('session.store');

        // The redirector keeps the session it was first given. A later
        // request would flash onto that old session.
        $this->app->forgetInstance('redirect');
    }

    private function centralConnection(): string
    {
        return (string) config('tenancy.database.central_connection');
    }

    private function redeem(CentralAdmin $admin, Tenant $tenant, int $userId): TestResponse
    {
        $url = $this->start($admin, $tenant, $userId);

        return $this->get($url)->assertRedirect('http://'.$tenant->primaryDomain->domain);
    }

    /**
     * @return array<string, mixed>
     */
    private function impersonation(Tenant $tenant, TestResponse $response): array
    {
        $sessionId = $response->getCookie(config('session.cookie'))->getValue();

        $payload = $tenant->run(function () use ($sessionId) {
            return DB::table('sessions')->where('id', $sessionId)->value('payload');
        });

        $this->assertIsString($payload);

        $data = unserialize(base64_decode($payload));
        $this->assertIsArray($data);
        $this->assertIsArray($data['impersonation'] ?? null);

        return $data['impersonation'];
    }
}
