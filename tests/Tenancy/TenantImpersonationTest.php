<?php

namespace Tests\Tenancy;

use App\Actions\Impersonation\EndImpersonation;
use App\Enums\CentralRole;
use App\Enums\ImpersonationContext;
use App\Enums\ImpersonationEndReason;
use App\Enums\ImpersonatorType;
use App\Enums\TenantRole;
use App\Events\ImpersonationStarted;
use App\Models\CentralAdmin;
use App\Models\ImpersonationLog;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;

class TenantImpersonationTest extends TenantTestCase
{
    public function test_an_admin_impersonates_a_user_and_lands_on_the_dashboard(): void
    {
        $memberId = $this->member();
        $login = $this->login('ada@acme.test');
        $before = $login->getCookie(config('session.cookie'))->getValue();

        $started = $this->replaySession($login)
            ->post($this->impersonateUrl($memberId));

        $started->assertRedirect('http://acme.platform.test/app');
        $after = $started->getCookie(config('session.cookie'))->getValue();
        $this->assertNotSame($before, $after);

        $this->replaySession($started)
            ->get('http://acme.platform.test/app')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.email', 'bea@acme.test')
                ->where('auth.user.name', 'Bea'));
    }

    public function test_an_admin_cannot_impersonate_another_admin_themselves_or_while_impersonating(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'name' => 'Ada',
            'email' => 'ada@acme.test',
        ]);
        $ids = $tenant->run(function () {
            $cam = User::factory()->admin()->create([
                'name' => 'Cam',
                'email' => 'cam@acme.test',
            ]);
            $bea = User::factory()->user()->create([
                'name' => 'Bea',
                'email' => 'bea@acme.test',
            ]);
            $cy = User::factory()->user()->create([
                'name' => 'Cy',
                'email' => 'cy@acme.test',
            ]);

            return [
                'ada' => (int) User::query()->where('email', 'ada@acme.test')->value('id'),
                'cam' => (int) $cam->id,
                'bea' => (int) $bea->id,
                'cy' => (int) $cy->id,
            ];
        });

        $login = $this->login('ada@acme.test');

        $this->replaySession($login)
            ->post($this->impersonateUrl($ids['cam']))
            ->assertForbidden();

        $this->replaySession($login)
            ->post($this->impersonateUrl($ids['ada']))
            ->assertForbidden();

        $this->replaySession($login)
            ->get('http://acme.platform.test/admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('auth.user.email', 'ada@acme.test'));

        $started = $this->replaySession($login)
            ->post($this->impersonateUrl($ids['bea']))
            ->assertRedirect('http://acme.platform.test/app');

        $this->replaySession($started)
            ->post($this->impersonateUrl($ids['cy']))
            ->assertForbidden();

        $this->replaySession($started)
            ->get('http://acme.platform.test/app')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('auth.user.email', 'bea@acme.test'));
    }

    public function test_a_tenant_user_cannot_impersonate(): void
    {
        $tenant = $this->tenant();
        $ids = $tenant->run(function () {
            $bea = User::factory()->user()->create([
                'name' => 'Bea',
                'email' => 'bea@acme.test',
            ]);
            $cy = User::factory()->user()->create([
                'name' => 'Cy',
                'email' => 'cy@acme.test',
            ]);

            return [
                'bea' => (int) $bea->id,
                'cy' => (int) $cy->id,
            ];
        });

        $login = $this->login('bea@acme.test');

        $this->replaySession($login)
            ->post($this->impersonateUrl($ids['cy']))
            ->assertForbidden();

        $this->replaySession($login)
            ->post($this->impersonateUrl($ids['bea']))
            ->assertForbidden();

        $this->replaySession($login)
            ->get('http://acme.platform.test/app')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('auth.user.email', 'bea@acme.test'));
    }

    public function test_a_user_id_resolves_only_inside_the_current_tenant(): void
    {
        $acme = $this->createTenant('acme', 'acme.platform.test', [
            'name' => 'Ada',
            'email' => 'ada@acme.test',
        ]);
        $globex = $this->createTenant('globex', 'globex.platform.test', [
            'name' => 'Gus',
            'email' => 'gus@globex.test',
        ]);
        $beaId = (int) $acme->run(function () {
            return User::factory()->user()->create([
                'name' => 'Bea',
                'email' => 'bea@acme.test',
            ])->id;
        });
        $ginaId = (int) $globex->run(function () {
            return User::factory()->user()->create([
                'name' => 'Gina',
                'email' => 'gina@globex.test',
            ])->id;
        });
        $onlyGlobexId = (int) $globex->run(function () {
            User::factory()->user()->create(['email' => 'extra@globex.test']);

            return User::factory()->user()->create([
                'name' => 'Only',
                'email' => 'only@globex.test',
            ])->id;
        });

        $this->assertSame($beaId, $ginaId);
        $this->assertNull($acme->run(fn () => User::query()->find($onlyGlobexId)));

        $login = $this->login('ada@acme.test');

        $this->replaySession($login)
            ->post($this->impersonateUrl($onlyGlobexId))
            ->assertNotFound();

        $this->replaySession($login)
            ->get('http://acme.platform.test/admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('auth.user.email', 'ada@acme.test'));

        $started = $this->replaySession($login)
            ->post($this->impersonateUrl($beaId));

        $started->assertRedirect('http://acme.platform.test/app');

        $this->replaySession($started)
            ->get('http://acme.platform.test/app')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.email', 'bea@acme.test')
                ->where('auth.user.name', 'Bea'));
    }

    public function test_a_tenant_impersonation_writes_an_audit_row(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'name' => 'Ada',
            'email' => 'ada@acme.test',
        ]);
        $tenant->update(['name' => 'Acme Incorporated']);
        $memberId = (int) $tenant->run(function () {
            return User::factory()->user()->create([
                'name' => 'Bea',
                'email' => 'bea@acme.test',
            ])->id;
        });
        $adminId = (int) $tenant->run(fn () => User::query()->where('email', 'ada@acme.test')->value('id'));

        $login = $this->login('ada@acme.test');

        $started = $this->replaySession($login)
            ->withServerVariables([
                'REMOTE_ADDR' => '203.0.113.44',
                'HTTP_USER_AGENT' => 'AuditBrowser/2.0',
            ])
            ->post($this->impersonateUrl($memberId));

        $started->assertRedirect('http://acme.platform.test/app');

        $this->assertSame(1, ImpersonationLog::query()->count());

        $log = ImpersonationLog::query()->firstOrFail();
        $session = $this->impersonation($tenant, $started);

        $this->assertSame('acme', $log->tenant_id);
        $this->assertSame('Acme Incorporated', $log->tenant_name);
        $this->assertSame(ImpersonationContext::Tenant, $log->context);
        $this->assertSame(ImpersonatorType::TenantUser, $log->impersonator_type);
        $this->assertSame($adminId, $log->impersonator_id);
        $this->assertSame('Ada', $log->impersonator_name);
        $this->assertSame('ada@acme.test', $log->impersonator_email);
        $this->assertSame((string) $memberId, $log->target_user_id);
        $this->assertSame('Bea', $log->target_name);
        $this->assertSame('bea@acme.test', $log->target_email);
        $this->assertSame('user', $log->target_role);
        $this->assertSame('203.0.113.44', $log->ip_address);
        $this->assertSame('AuditBrowser/2.0', $log->user_agent);
        $this->assertNull($log->ended_at);
        $this->assertSame($log->id, $session['audit_log_id']);
        $this->assertSame('tenant', $session['context']);
        $this->assertSame('tenant_user', $session['impersonator_type']);
        $this->assertSame('http://acme.platform.test/admin/users', $session['return_url']);
    }

    public function test_an_owner_impersonated_by_central_can_impersonate_a_user(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'name' => 'Ada',
            'email' => 'ada@acme.test',
        ]);
        $memberId = (int) $tenant->run(function () {
            return User::factory()->user()->create([
                'name' => 'Bea',
                'email' => 'bea@acme.test',
            ])->id;
        });
        $adminId = (int) $tenant->run(fn () => User::query()->where('email', 'ada@acme.test')->value('id'));
        $central = CentralAdmin::factory()->create([
            'name' => 'Sam Support',
            'email' => 'sam@platform.test',
            'role' => CentralRole::Support,
        ]);

        $redeem = $this->redeemCentral($central, $tenant, $adminId);

        $started = $this->replaySession($redeem)
            ->post($this->impersonateUrl($memberId))
            ->assertRedirect('http://acme.platform.test/app');

        $this->replaySession($started)
            ->get('http://acme.platform.test/app')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('auth.user.email', 'bea@acme.test'));

        $this->assertSame(2, ImpersonationLog::query()->count());
    }

    public function test_a_tenant_impersonation_is_cancelled_when_it_cannot_be_recorded(): void
    {
        Event::forget(ImpersonationStarted::class);
        Event::listen(ImpersonationStarted::class, function (ImpersonationStarted $event): void {
            throw new RuntimeException('audit write failed');
        });

        $memberId = $this->member();
        $login = $this->login('ada@acme.test');

        $started = $this->replaySession($login)
            ->post($this->impersonateUrl($memberId));

        $started->assertRedirect('http://acme.platform.test/admin/users');
        $started->assertSessionHas('error', 'The impersonation could not be recorded, so it was cancelled.');
        $started->assertSessionMissing('impersonation_stack');
        $this->assertSame(0, ImpersonationLog::query()->count());

        $this->replaySession($started)
            ->get('http://acme.platform.test/admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('auth.user.email', 'ada@acme.test'));
    }

    public function test_stop_restores_exactly_the_original_admin(): void
    {
        $tenant = $this->tenant();
        $memberId = (int) $tenant->run(function () {
            return User::factory()->user()->create([
                'name' => 'Bea',
                'email' => 'bea@acme.test',
            ])->id;
        });
        $adminId = (int) $tenant->run(fn () => User::query()->where('email', 'ada@acme.test')->value('id'));

        $login = $this->login('ada@acme.test');
        $started = $this->replaySession($login)
            ->post($this->impersonateUrl($memberId))
            ->assertRedirect('http://acme.platform.test/app');

        $stop = $this->replaySession($started)
            ->post('http://acme.platform.test/impersonation/stop');

        $stop->assertRedirect('http://acme.platform.test/admin/users');
        $stop->assertSessionMissing('impersonation_stack');

        $sessionId = $stop->getCookie(config('session.cookie'))->getValue();
        $tenant->run(function () use ($sessionId, $adminId) {
            $this->assertSame(
                $adminId,
                (int) DB::table('sessions')->where('id', $sessionId)->value('user_id'),
            );
        });

        $this->replaySession($stop)
            ->get('http://acme.platform.test/admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.email', 'ada@acme.test')
                ->where('auth.user.name', 'Ada')
                ->where('impersonation', null));

        $log = ImpersonationLog::query()->firstOrFail();
        $this->assertSame(ImpersonationEndReason::Stopped, $log->ended_reason);
        $this->assertNotNull($log->ended_at);
    }

    public function test_stop_signs_out_when_the_original_admin_was_deleted(): void
    {
        [$tenant, $memberId, $adminId] = $this->adminAndMember();

        $started = $this->replaySession($this->login('ada@acme.test'))
            ->post($this->impersonateUrl($memberId))
            ->assertRedirect('http://acme.platform.test/app');

        $tenant->run(fn () => User::query()->whereKey($adminId)->delete());

        $stop = $this->replaySession($started)
            ->post('http://acme.platform.test/impersonation/stop');

        $stop->assertRedirect('http://acme.platform.test/login');
        $stop->assertSessionHas('error', $this->unavailableAdminMessage());
        $this->assertGuest('tenant');
        $this->assertSame(ImpersonationEndReason::Stopped, ImpersonationLog::query()->firstOrFail()->ended_reason);
    }

    public function test_stop_signs_out_when_the_original_admin_was_demoted(): void
    {
        [$tenant, $memberId, $adminId] = $this->adminAndMember();

        $started = $this->replaySession($this->login('ada@acme.test'))
            ->post($this->impersonateUrl($memberId))
            ->assertRedirect('http://acme.platform.test/app');

        $tenant->run(function () use ($adminId) {
            $admin = User::query()->findOrFail($adminId);
            $admin->role = TenantRole::User;
            $admin->save();
        });

        $stop = $this->replaySession($started)
            ->post('http://acme.platform.test/impersonation/stop');

        $stop->assertRedirect('http://acme.platform.test/login');
        $stop->assertSessionHas('error', $this->unavailableAdminMessage());
        $this->assertGuest('tenant');
        $this->assertSame(ImpersonationEndReason::Stopped, ImpersonationLog::query()->firstOrFail()->ended_reason);
    }

    public function test_log_out_during_a_tenant_impersonation_signs_out_completely(): void
    {
        $memberId = $this->member();
        $started = $this->replaySession($this->login('ada@acme.test'))
            ->post($this->impersonateUrl($memberId))
            ->assertRedirect('http://acme.platform.test/app');

        $logout = $this->replaySession($started)->post(
            'http://acme.platform.test/logout',
            [],
            ['X-Inertia' => 'true'],
        );

        $logout->assertRedirect('http://acme.platform.test/login');
        $logout->assertSessionMissing('impersonation_stack');
        $this->assertGuest('tenant');

        $this->replaySession($logout)
            ->get('http://acme.platform.test/admin')
            ->assertRedirect(route('tenant.login'));

        $log = ImpersonationLog::query()->firstOrFail();
        $this->assertSame(ImpersonationEndReason::LoggedOut, $log->ended_reason);
        $this->assertNotNull($log->ended_at);
    }

    public function test_the_session_id_changes_when_switching_users_in_either_direction(): void
    {
        $memberId = $this->member();
        $login = $this->login('ada@acme.test');
        $adminSession = $login->getCookie(config('session.cookie'))->getValue();

        $started = $this->replaySession($login)
            ->post($this->impersonateUrl($memberId))
            ->assertRedirect('http://acme.platform.test/app');
        $impersonatingSession = $started->getCookie(config('session.cookie'))->getValue();

        $this->assertNotSame($adminSession, $impersonatingSession);

        $stopped = $this->replaySession($started)
            ->post('http://acme.platform.test/impersonation/stop');
        $restoredSession = $stopped->getCookie(config('session.cookie'))->getValue();

        $this->assertNotSame($impersonatingSession, $restoredSession);

        $this->replaySession($stopped)
            ->get('http://acme.platform.test/admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('auth.user.email', 'ada@acme.test'));
    }

    public function test_password_and_email_changes_are_blocked_during_a_tenant_impersonation(): void
    {
        $tenant = $this->tenant();
        $memberId = (int) $tenant->run(function () {
            return User::factory()->user()->create([
                'name' => 'Bea',
                'email' => 'bea@acme.test',
                'password' => 'password',
            ])->id;
        });

        $started = $this->replaySession($this->login('ada@acme.test'))
            ->post($this->impersonateUrl($memberId))
            ->assertRedirect('http://acme.platform.test/app');

        $this->replaySession($started)
            ->put('http://acme.platform.test/app/account/password', [
                'current_password' => 'password',
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ])
            ->assertForbidden()
            ->assertSessionHas('error', 'You cannot change a password while impersonating.');

        $this->replaySession($started)
            ->put('http://acme.platform.test/app/account/profile', [
                'name' => 'Bea',
                'email' => 'bea.changed@acme.test',
                'current_password' => 'password',
            ])
            ->assertForbidden()
            ->assertSessionHas('error', 'You cannot change an email address while impersonating.');

        $tenant->run(function () use ($memberId) {
            $bea = User::query()->findOrFail($memberId);
            $this->assertSame('bea@acme.test', $bea->email);
            $this->assertTrue(Hash::check('password', $bea->password));
        });
    }

    public function test_the_time_limit_restores_the_admin_or_signs_out(): void
    {
        $tenant = $this->tenant();
        $memberId = (int) $tenant->run(function () {
            return User::factory()->user()->create([
                'name' => 'Bea',
                'email' => 'bea@acme.test',
            ])->id;
        });
        $adminId = (int) $tenant->run(fn () => User::query()->where('email', 'ada@acme.test')->value('id'));

        $started = $this->replaySession($this->login('ada@acme.test'))
            ->post($this->impersonateUrl($memberId))
            ->assertRedirect('http://acme.platform.test/app');

        $this->travel(61)->minutes();

        $expired = $this->replaySession($started)
            ->get('http://acme.platform.test/app');

        $expired->assertRedirect('http://acme.platform.test/admin/users');

        $this->replaySession($expired)
            ->get('http://acme.platform.test/admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('auth.user.email', 'ada@acme.test'));

        $this->assertSame(ImpersonationEndReason::Expired, ImpersonationLog::query()->firstOrFail()->ended_reason);

        $this->discardSession();
        $this->travelBack();

        $again = $this->replaySession($this->login('ada@acme.test'))
            ->post($this->impersonateUrl($memberId))
            ->assertRedirect('http://acme.platform.test/app');

        $tenant->run(function () use ($adminId) {
            $admin = User::query()->findOrFail($adminId);
            $admin->role = TenantRole::User;
            $admin->save();
        });

        $this->travel(61)->minutes();

        $signedOut = $this->replaySession($again)
            ->get('http://acme.platform.test/app');

        $signedOut->assertRedirect('http://acme.platform.test/login');
        $signedOut->assertSessionHas('error', $this->unavailableAdminMessage());
        $this->assertGuest('tenant');
        $this->assertSame(
            2,
            ImpersonationLog::query()->where('ended_reason', ImpersonationEndReason::Expired)->count(),
        );
    }

    private function unavailableAdminMessage(): string
    {
        return EndImpersonation::UNAVAILABLE_ADMIN;
    }

    /**
     * @return array{0: Tenant, 1: int, 2: int}
     */
    private function adminAndMember(): array
    {
        $tenant = $this->tenant();
        $memberId = (int) $tenant->run(function () {
            return User::factory()->user()->create([
                'name' => 'Bea',
                'email' => 'bea@acme.test',
            ])->id;
        });
        $adminId = (int) $tenant->run(fn () => User::query()->where('email', 'ada@acme.test')->value('id'));

        return [$tenant, $memberId, $adminId];
    }

    private function member(): int
    {
        $tenant = $this->tenant();

        return (int) $tenant->run(function () {
            return User::factory()->user()->create([
                'name' => 'Bea',
                'email' => 'bea@acme.test',
            ])->id;
        });
    }

    private function tenant(): Tenant
    {
        return $this->createTenant('acme', 'acme.platform.test', [
            'name' => 'Ada',
            'email' => 'ada@acme.test',
        ]);
    }

    private function login(string $email): TestResponse
    {
        return $this->post('http://acme.platform.test/login', [
            'email' => $email,
            'password' => 'password',
        ])->assertRedirect($this->tenantAreaHome('acme.platform.test', $email));
    }

    private function impersonateUrl(int $userId): string
    {
        return 'http://acme.platform.test/admin/users/'.$userId.'/impersonate';
    }

    private function redeemCentral(CentralAdmin $admin, Tenant $tenant, int $userId): TestResponse
    {
        $this->markOwner($tenant);
        $this->discardSession();

        $response = $this->actingAs($admin, 'central')->post(
            route('central.tenants.impersonate-owner', $tenant),
            [],
            ['X-Inertia' => 'true'],
        );

        $response->assertStatus(409);

        $url = (string) $response->headers->get('X-Inertia-Location');
        $this->discardSession();

        return $this->get($url)->assertRedirect('http://acme.platform.test');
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
        $this->app->forgetInstance('redirect');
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
        $this->assertIsArray($data['impersonation_stack'] ?? null);
        $this->assertNotEmpty($data['impersonation_stack']);

        return $data['impersonation_stack'][array_key_last($data['impersonation_stack'])];
    }
}
