<?php

namespace Tests\Tenancy;

use App\Enums\CentralRole;
use App\Enums\ImpersonationContext;
use App\Enums\ImpersonationEndReason;
use App\Enums\ImpersonatorType;
use App\Events\ImpersonationStarted;
use App\Models\CentralAdmin;
use App\Models\ImpersonationLog;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use LogicException;
use RuntimeException;

class ImpersonationAuditTest extends TenantTestCase
{
    public function test_starting_a_central_impersonation_writes_one_audit_row(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'name' => 'Ada',
            'email' => 'ada@acme.test',
        ]);
        $tenant->update(['name' => 'Acme Incorporated']);
        $adaId = (int) $tenant->run(fn () => User::query()->where('email', 'ada@acme.test')->value('id'));
        $admin = CentralAdmin::factory()->create([
            'name' => 'Sam Support',
            'email' => 'sam@platform.test',
            'role' => CentralRole::Support,
        ]);

        $url = $this->start($admin, $tenant, $adaId);

        $redeem = $this->withServerVariables([
            'REMOTE_ADDR' => '203.0.113.44',
            'HTTP_USER_AGENT' => 'AuditBrowser/2.0',
        ])->get($url);

        $redeem->assertRedirect('http://acme.platform.test');

        $this->assertSame(1, ImpersonationLog::query()->count());

        $log = ImpersonationLog::query()->firstOrFail();
        $session = $this->impersonation($tenant, $redeem);

        $this->assertSame('acme', $log->tenant_id);
        $this->assertSame('Acme Incorporated', $log->tenant_name);
        $this->assertSame(ImpersonationContext::Central, $log->context);
        $this->assertSame(ImpersonatorType::CentralAdmin, $log->impersonator_type);
        $this->assertSame($admin->id, $log->impersonator_id);
        $this->assertSame('Sam Support', $log->impersonator_name);
        $this->assertSame('sam@platform.test', $log->impersonator_email);
        $this->assertSame((string) $adaId, $log->target_user_id);
        $this->assertSame('Ada', $log->target_name);
        $this->assertSame('ada@acme.test', $log->target_email);
        $this->assertSame('admin', $log->target_role);
        $this->assertSame(1, $log->depth);
        $this->assertNull($log->parent_log_id);
        $this->assertSame(ImpersonatorType::CentralAdmin, $log->real_actor_type);
        $this->assertSame($admin->id, $log->real_actor_id);
        $this->assertSame('Sam Support', $log->real_actor_name);
        $this->assertSame('sam@platform.test', $log->real_actor_email);
        $this->assertTrue($log->started_at->equalTo($session['started_at']));
        $this->assertNull($log->ended_at);
        $this->assertNull($log->ended_reason);
        $this->assertSame('203.0.113.44', $log->ip_address);
        $this->assertSame('AuditBrowser/2.0', $log->user_agent);
        $this->assertSame($log->id, $session['audit_log_id']);
    }

    public function test_history_survives_deleting_the_user_and_the_tenant(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'name' => 'Ada',
            'email' => 'ada@acme.test',
        ]);
        $tenant->update(['name' => 'Acme Incorporated']);
        $adaId = (int) $tenant->run(fn () => User::query()->where('email', 'ada@acme.test')->value('id'));
        $admin = CentralAdmin::factory()->create([
            'name' => 'Sam Support',
            'email' => 'sam@platform.test',
            'role' => CentralRole::Support,
        ]);

        $this->get($this->start($admin, $tenant, $adaId))
            ->assertRedirect('http://acme.platform.test');

        $logId = ImpersonationLog::query()->value('id');
        $this->assertNotNull($logId);

        $tenant->run(function () use ($adaId) {
            User::query()->whereKey($adaId)->delete();
            $this->assertNull(User::query()->find($adaId));
        });

        if (tenancy()->initialized) {
            tenancy()->end();
        }

        $tenant->delete();
        $this->assertNull(Tenant::query()->find('acme'));

        $log = ImpersonationLog::query()->find($logId);

        $this->assertNotNull($log);
        $this->assertSame('acme', $log->tenant_id);
        $this->assertSame('Acme Incorporated', $log->tenant_name);
        $this->assertSame('Ada', $log->target_name);
        $this->assertSame('ada@acme.test', $log->target_email);
        $this->assertSame((string) $adaId, $log->target_user_id);
    }

    public function test_stop_sets_ended_at_and_reason_stopped(): void
    {
        [$tenant, $admin, $userId, $redeem] = $this->impersonate();

        $stop = $this->replaySession($redeem)
            ->post('http://acme.platform.test/impersonation/stop');

        $stop->assertRedirect(central_url('/tenants/acme'));
        $stop->assertSessionMissing('impersonation_stack');

        $log = ImpersonationLog::query()->firstOrFail();

        $this->assertNotNull($log->ended_at);
        $this->assertSame(ImpersonationEndReason::Stopped, $log->ended_reason);
        $this->assertTrue($log->ended_at->greaterThanOrEqualTo($log->started_at));
        $this->assertGuest('tenant');
    }

    public function test_log_out_sets_ended_reason_logged_out(): void
    {
        [$tenant, $admin, $userId, $redeem] = $this->impersonate();

        $logout = $this->replaySession($redeem)->post(
            'http://acme.platform.test/logout',
            [],
            ['X-Inertia' => 'true'],
        );

        $logout->assertRedirect('http://acme.platform.test/login');
        $logout->assertSessionMissing('impersonation_stack');

        $log = ImpersonationLog::query()->firstOrFail();

        $this->assertNotNull($log->ended_at);
        $this->assertSame(ImpersonationEndReason::LoggedOut, $log->ended_reason);
        $this->assertGuest('tenant');
    }

    public function test_the_end_listener_ignores_a_missing_audit_id(): void
    {
        [$tenant, $admin, $userId, $redeem] = $this->impersonate();
        $this->forgetAuditLogId($tenant, $redeem);

        $stop = $this->replaySession($redeem)
            ->post('http://acme.platform.test/impersonation/stop');

        $stop->assertRedirect(central_url('/tenants/acme'));

        $log = ImpersonationLog::query()->firstOrFail();

        $this->assertNull($log->ended_at);
        $this->assertNull($log->ended_reason);
        $this->assertGuest('tenant');
    }

    public function test_an_impersonation_is_cancelled_when_it_cannot_be_recorded(): void
    {
        Event::forget(ImpersonationStarted::class);
        Event::listen(ImpersonationStarted::class, function (ImpersonationStarted $event): void {
            throw new RuntimeException('audit write failed');
        });

        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'email' => 'ada@acme.test',
        ]);
        $admin = CentralAdmin::factory()->create([
            'name' => 'Sam Support',
            'email' => 'sam@platform.test',
            'role' => CentralRole::Support,
        ]);
        $userId = (int) $tenant->run(fn () => User::query()->where('email', 'ada@acme.test')->value('id'));

        $redeem = $this->get($this->start($admin, $tenant, $userId));

        $redeem->assertRedirect('http://acme.platform.test/login');
        $redeem->assertSessionHas('error', 'The impersonation could not be recorded, so it was cancelled.');
        $this->assertGuest('tenant');
        $this->assertSame(0, ImpersonationLog::query()->count());
        $this->assertArrayNotHasKey('impersonation_stack', $this->sessionPayload($tenant, $redeem));

        $this->replaySession($redeem)
            ->get('http://acme.platform.test/login')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tenant/Login')
                ->where('flash.error', 'The impersonation could not be recorded, so it was cancelled.'));

        $this->replaySession($redeem)
            ->get('http://acme.platform.test/admin')
            ->assertRedirect(route('tenant.login'));
    }

    public function test_the_time_limit_ends_an_impersonation_as_expired(): void
    {
        $this->assertSame(60, config('impersonation.max_minutes'));

        [$tenant, $admin, $userId, $redeem] = $this->impersonate();

        $this->travel(61)->minutes();

        $expired = $this->replaySession($redeem)
            ->get('http://acme.platform.test/admin');

        $expired->assertRedirect(central_url('/tenants/acme'));
        $expired->assertSessionMissing('impersonation_stack');

        $log = ImpersonationLog::query()->firstOrFail();
        $this->assertSame(ImpersonationEndReason::Expired, $log->ended_reason);
        $this->assertNotNull($log->ended_at);
        $this->assertGuest('tenant');

        $this->discardSession();

        $again = $this->get($this->start($admin, $tenant, $userId))
            ->assertRedirect('http://acme.platform.test');

        $this->travel(61)->minutes();

        // An Inertia GET without the current asset version is rewritten into
        // a reload of this URL, which would hide the central redirect.
        $inertia = $this->replaySession($again)->get(
            'http://acme.platform.test/admin',
            $this->inertiaHeaders(),
        );

        $inertia->assertStatus(409);
        $this->assertSame(central_url('/tenants/acme'), $inertia->headers->get('X-Inertia-Location'));
        $this->assertSame(2, ImpersonationLog::query()->count());
        $this->assertTrue(
            ImpersonationLog::query()->whereNull('ended_at')->doesntExist(),
        );
        $this->assertSame(
            2,
            ImpersonationLog::query()->where('ended_reason', ImpersonationEndReason::Expired)->count(),
        );
    }

    public function test_an_impersonation_inside_the_limit_stays_open(): void
    {
        [, , , $redeem] = $this->impersonate();

        $this->travel(59)->minutes();

        $this->replaySession($redeem)
            ->get('http://acme.platform.test/admin')
            ->assertOk();

        $this->assertNull(ImpersonationLog::query()->firstOrFail()->ended_at);
        $this->assertAuthenticated('tenant');
    }

    public function test_the_time_limit_does_not_end_a_normal_session(): void
    {
        $this->createTenant('acme', 'acme.platform.test', [
            'email' => 'ada@acme.test',
        ]);

        $this->post('http://acme.platform.test/login', [
            'email' => 'ada@acme.test',
            'password' => 'password',
        ])->assertRedirect(route('tenant.admin.dashboard'));

        $this->travel(61)->minutes();

        $this->get('http://acme.platform.test/admin')->assertOk();
        $this->assertAuthenticated('tenant');
        $this->assertSame(0, ImpersonationLog::query()->count());
    }

    public function test_the_stale_command_closes_old_open_rows_and_leaves_recent_ones(): void
    {
        $this->travelTo('2026-11-29 12:00:00');

        $max = (int) config('impersonation.max_minutes');
        $oldStart = now()->copy()->subMinutes($max + 11);
        $boundaryStart = now()->copy()->subMinutes($max + 10);
        $recentStart = now()->copy()->subMinutes($max + 9);
        $alreadyEndedAt = now()->copy()->subHour();

        $old = $this->openLog(['started_at' => $oldStart]);
        $boundary = $this->openLog(['started_at' => $boundaryStart]);
        $recent = $this->openLog(['started_at' => $recentStart]);
        $alreadyEnded = $this->openLog([
            'started_at' => now()->copy()->subMinutes($max + 30),
            'ended_at' => $alreadyEndedAt,
            'ended_reason' => ImpersonationEndReason::Stopped,
        ]);

        $this->artisan('impersonation:close-stale')
            ->expectsOutput('Closed 1 stale impersonation logs.')
            ->assertSuccessful();

        $old->refresh();
        $boundary->refresh();
        $recent->refresh();
        $alreadyEnded->refresh();

        $this->assertSame(ImpersonationEndReason::Expired, $old->ended_reason);
        $this->assertSame(
            $oldStart->copy()->addMinutes($max)->format('Y-m-d H:i:s'),
            $old->ended_at->format('Y-m-d H:i:s'),
        );
        $this->assertNull($boundary->ended_at);
        $this->assertNull($boundary->ended_reason);
        $this->assertNull($recent->ended_at);
        $this->assertSame(ImpersonationEndReason::Stopped, $alreadyEnded->ended_reason);
        $this->assertSame($alreadyEndedAt->format('Y-m-d H:i:s'), $alreadyEnded->ended_at->format('Y-m-d H:i:s'));
    }

    public function test_close_stale_runs_every_ten_minutes(): void
    {
        $this->app->make(Kernel::class);

        $event = collect(app(Schedule::class)->events())
            ->first(fn ($event) => str_contains((string) $event->command, 'impersonation:close-stale'));

        $this->assertNotNull($event);
        $this->assertSame('*/10 * * * *', $event->expression);
    }

    public function test_an_open_log_can_be_ended_once_and_nothing_else_can_change(): void
    {
        $log = $this->openLog();

        $log->target_email = 'changed@acme.test';

        try {
            $log->save();
            $this->fail('A snapshot column was changed.');
        } catch (LogicException) {
            $log->refresh();
            $this->assertSame('ada@acme.test', $log->target_email);
        }

        $log->ended_at = '2026-11-29 13:00:00';
        $log->ended_reason = ImpersonationEndReason::Stopped;
        $log->save();

        $log->ended_at = '2026-11-29 14:00:00';

        try {
            $log->save();
            $this->fail('ended_at was changed a second time.');
        } catch (LogicException) {
            $log->refresh();
            $this->assertSame('2026-11-29 13:00:00', $log->ended_at->format('Y-m-d H:i:s'));
            $this->assertSame(ImpersonationEndReason::Stopped, $log->ended_reason);
        }

        try {
            $log->delete();
            $this->fail('An impersonation log was deleted.');
        } catch (LogicException) {
            $this->assertNotNull(ImpersonationLog::query()->find($log->id));
        }
    }

    public function test_ending_a_row_twice_keeps_the_first_ending(): void
    {
        $log = $this->openLog();
        $first = Carbon::parse('2026-11-29 13:00:00');
        $second = Carbon::parse('2026-11-29 14:00:00');

        $this->assertTrue(ImpersonationLog::markEnded($log->id, ImpersonationEndReason::Stopped, $first));
        $this->assertFalse(ImpersonationLog::markEnded($log->id, ImpersonationEndReason::Expired, $second));

        $log->refresh();

        $this->assertSame('2026-11-29 13:00:00', $log->ended_at->format('Y-m-d H:i:s'));
        $this->assertSame(ImpersonationEndReason::Stopped, $log->ended_reason);
    }

    /**
     * @return array{0: Tenant, 1: CentralAdmin, 2: int, 3: TestResponse}
     */
    private function impersonate(): array
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'email' => 'ada@acme.test',
        ]);
        $admin = CentralAdmin::factory()->create([
            'name' => 'Sam Support',
            'email' => 'sam@platform.test',
            'role' => CentralRole::Support,
        ]);
        $userId = (int) $tenant->run(fn () => User::query()->where('email', 'ada@acme.test')->value('id'));
        $redeem = $this->get($this->start($admin, $tenant, $userId))
            ->assertRedirect('http://acme.platform.test');

        return [$tenant, $admin, $userId, $redeem];
    }

    private function forgetAuditLogId(Tenant $tenant, TestResponse $response): void
    {
        $sessionId = $response->getCookie(config('session.cookie'))->getValue();

        $tenant->run(function () use ($sessionId) {
            $payload = DB::table('sessions')->where('id', $sessionId)->value('payload');
            $data = unserialize(base64_decode((string) $payload));
            $index = array_key_last($data['impersonation_stack']);
            unset($data['impersonation_stack'][$index]['audit_log_id']);

            DB::table('sessions')->where('id', $sessionId)->update([
                'payload' => base64_encode(serialize($data)),
            ]);
        });
    }

    /**
     * @return array<string, string>
     */
    private function inertiaHeaders(): array
    {
        $manifest = public_path('build/manifest.json');

        return [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => is_file($manifest) ? (string) hash_file('xxh128', $manifest) : '',
        ];
    }

    private function start(CentralAdmin $admin, Tenant $tenant, int $userId): string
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
        $this->app->forgetInstance('redirect');
    }

    /**
     * @return array<string, mixed>
     */
    private function impersonation(Tenant $tenant, TestResponse $response): array
    {
        $data = $this->sessionPayload($tenant, $response);
        $this->assertIsArray($data['impersonation_stack'] ?? null);
        $this->assertNotEmpty($data['impersonation_stack']);

        return $data['impersonation_stack'][array_key_last($data['impersonation_stack'])];
    }

    /**
     * @return array<string, mixed>
     */
    private function sessionPayload(Tenant $tenant, TestResponse $response): array
    {
        $sessionId = $response->getCookie(config('session.cookie'))->getValue();

        $payload = $tenant->run(function () use ($sessionId) {
            return DB::table('sessions')->where('id', $sessionId)->value('payload');
        });

        $this->assertIsString($payload);

        $data = unserialize(base64_decode($payload));
        $this->assertIsArray($data);

        return $data;
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function openLog(array $overrides = []): ImpersonationLog
    {
        return ImpersonationLog::query()->create(array_merge([
            'tenant_id' => 'acme',
            'tenant_name' => 'Acme',
            'context' => 'central',
            'impersonator_type' => 'central_admin',
            'impersonator_id' => 4,
            'impersonator_name' => 'Sam Support',
            'impersonator_email' => 'sam@platform.test',
            'target_user_id' => '9',
            'target_name' => 'Ada',
            'target_email' => 'ada@acme.test',
            'target_role' => 'admin',
            'started_at' => '2026-11-29 12:00:00',
            'ip_address' => '203.0.113.44',
            'user_agent' => 'AuditBrowser/2.0',
        ], $overrides));
    }
}
