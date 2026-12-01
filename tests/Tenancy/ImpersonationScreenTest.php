<?php

namespace Tests\Tenancy;

use App\Enums\CentralRole;
use App\Enums\ImpersonationContext;
use App\Enums\ImpersonationEndReason;
use App\Enums\ImpersonatorType;
use App\Models\CentralAdmin;
use App\Models\ImpersonationLog;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

class ImpersonationScreenTest extends TenantTestCase
{
    public function test_the_users_pages_offer_log_in_as_only_for_a_user(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'name' => 'Ada',
            'email' => 'ada@acme.test',
        ]);

        $ids = $tenant->run(function () {
            $bea = User::factory()->user()->create([
                'name' => 'Bea',
                'email' => 'bea@acme.test',
            ]);
            $cam = User::factory()->admin()->create([
                'name' => 'Cam',
                'email' => 'cam@acme.test',
            ]);

            return [
                'ada' => (int) User::query()->where('email', 'ada@acme.test')->value('id'),
                'bea' => (int) $bea->id,
                'cam' => (int) $cam->id,
            ];
        });

        $this->post('http://acme.platform.test/login', [
            'email' => 'ada@acme.test',
            'password' => 'password',
        ])->assertRedirect(route('tenant.admin.dashboard'));

        $this->get('http://acme.platform.test/admin/users')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tenant/Users/Index')
                ->where('users.data.0.name', 'Ada')
                ->where('users.data.0.canImpersonate', false)
                ->where('users.data.1.name', 'Bea')
                ->where('users.data.1.canImpersonate', true)
                ->where('users.data.2.name', 'Cam')
                ->where('users.data.2.canImpersonate', false));

        $this->get('http://acme.platform.test/admin/users/'.$ids['bea'].'/edit')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tenant/Users/Edit')
                ->where('canImpersonate', true));

        $this->get('http://acme.platform.test/admin/users/'.$ids['ada'].'/edit')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('canImpersonate', false));

        $this->get('http://acme.platform.test/admin/users/'.$ids['cam'].'/edit')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('canImpersonate', false));
    }

    public function test_the_owner_impersonated_by_central_can_log_in_as_a_user(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'name' => 'Ada',
            'email' => 'ada@acme.test',
        ]);

        $beaId = (int) $tenant->run(function () {
            return User::factory()->user()->create([
                'name' => 'Bea',
                'email' => 'bea@acme.test',
            ])->id;
        });
        $adaId = (int) $tenant->run(fn () => User::query()->where('email', 'ada@acme.test')->value('id'));

        $redeem = $this->redeemCentral(
            $this->admin(CentralRole::Support, 'Sam Support'),
            $tenant,
            $adaId,
        );

        $this->replaySession($redeem)
            ->get('http://acme.platform.test/admin/users')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.email', 'ada@acme.test')
                ->where('impersonation.chain.0.name', 'Sam Support')
                ->where('impersonation.stopLabel', 'Back to central admin')
                ->where('users.data', function ($rows) {
                    $rows = collect($rows);
                    $bea = $rows->firstWhere('name', 'Bea');
                    $ada = $rows->firstWhere('name', 'Ada');

                    return $bea['canImpersonate'] === true
                        && $ada['canImpersonate'] === false;
                }));

        $this->replaySession($redeem)
            ->get('http://acme.platform.test/admin/users/'.$beaId.'/edit')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('canImpersonate', true));
    }

    public function test_the_banner_and_stop_return_the_admin_to_the_users_page(): void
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

        $login = $this->post('http://acme.platform.test/login', [
            'email' => 'ada@acme.test',
            'password' => 'password',
        ])->assertRedirect(route('tenant.admin.dashboard'));

        $started = $this->replaySession($login)
            ->post('http://acme.platform.test/admin/users/'.$memberId.'/impersonate')
            ->assertRedirect('http://acme.platform.test/app');

        $this->replaySession($started)
            ->get('http://acme.platform.test/app')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tenant/App/Dashboard')
                ->where('auth.user.name', 'Bea')
                ->where('auth.user.email', 'bea@acme.test')
                ->where('impersonation.chain', [
                    ['name' => 'Ada', 'kind' => 'admin'],
                    ['name' => 'Bea', 'kind' => 'user'],
                ])
                ->where('impersonation.canStop', true)
                ->where('impersonation.stopLabel', 'Back to Ada'));

        $stop = $this->replaySession($started)
            ->post('http://acme.platform.test/impersonation/stop');

        $stop->assertRedirect('http://acme.platform.test/admin/users');
        $stop->assertSessionMissing('impersonation_stack');

        $this->replaySession($stop)
            ->get('http://acme.platform.test/admin/users')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tenant/Users/Index')
                ->where('auth.user.name', 'Ada')
                ->where('auth.user.email', 'ada@acme.test')
                ->where('impersonation', null));
    }

    public function test_a_super_admin_can_open_the_audit_log(): void
    {
        $this->log([
            'started_at' => Carbon::parse('2026-11-29 09:00:00'),
            'ended_at' => Carbon::parse('2026-11-29 09:01:00'),
            'context' => ImpersonationContext::Tenant,
            'impersonator_type' => ImpersonatorType::TenantUser,
            'impersonator_name' => 'Ada',
            'impersonator_email' => 'ada@acme.test',
            'target_name' => 'Cy',
            'target_role' => 'user',
            'ended_reason' => ImpersonationEndReason::LoggedOut,
            'ip_address' => '198.51.100.4',
        ]);
        $this->log([
            'started_at' => Carbon::parse('2026-11-29 10:00:00'),
            'ended_at' => Carbon::parse('2026-11-29 11:05:00'),
            'context' => ImpersonationContext::Central,
            'impersonator_type' => ImpersonatorType::CentralAdmin,
            'impersonator_name' => 'Sam Support',
            'impersonator_email' => 'sam@platform.test',
            'target_name' => 'Bea',
            'target_role' => 'admin',
            'ended_reason' => ImpersonationEndReason::Stopped,
            'ip_address' => '203.0.113.10',
        ]);

        $this->actingAs($this->admin(CentralRole::SuperAdmin), 'central')
            ->get('http://platform.test/impersonations')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Central/Impersonations/Index')
                ->where('logs.per_page', 20)
                ->where('logs.total', 2)
                ->where('logs.data.0.started_at', 'Nov 29, 2026 10:00 AM')
                ->where('logs.data.0.ended_at', 'Nov 29, 2026 11:05 AM')
                ->where('logs.data.0.ended_label', 'Nov 29, 2026 11:05 AM')
                ->where('logs.data.0.open', false)
                ->where('logs.data.0.duration', '1 hour 5 minutes')
                ->where('logs.data.0.impersonator_name', 'Sam Support')
                ->where('logs.data.0.impersonator_email', 'sam@platform.test')
                ->where('logs.data.0.impersonator_label', 'Central admin')
                ->where('logs.data.0.target_name', 'Bea')
                ->where('logs.data.0.target_role', 'admin')
                ->where('logs.data.0.target_role_label', 'Admin')
                ->where('logs.data.0.tenant_id', 'acme')
                ->where('logs.data.0.tenant_name', 'Acme')
                ->where('logs.data.0.context', 'central')
                ->where('logs.data.0.context_label', 'Central')
                ->where('logs.data.0.ended_reason', 'stopped')
                ->where('logs.data.0.ended_reason_label', 'Stopped')
                ->where('logs.data.0.ip_address', '203.0.113.10')
                ->where('logs.data.1.impersonator_label', 'Tenant admin')
                ->where('logs.data.1.context_label', 'Tenant')
                ->where('logs.data.1.target_role_label', 'User')
                ->where('logs.data.1.duration', '1 minute')
                ->where('logs.data.1.ended_reason', 'logged_out')
                ->where('logs.data.1.ended_reason_label', 'Logged out')
                ->where('filters.tenant', '')
                ->where('filters.context', 'all')
                ->where('filters.status', 'all')
                ->where('filters.search', '')
                ->where('tenants.0.id', 'acme')
                ->where('tenants.0.name', 'Acme'));
    }

    public function test_support_cannot_open_the_audit_log(): void
    {
        $this->actingAs($this->admin(CentralRole::Support), 'central')
            ->get('http://platform.test/impersonations')
            ->assertForbidden();
    }

    public function test_a_guest_is_sent_to_the_central_login(): void
    {
        $this->get('http://platform.test/impersonations')
            ->assertRedirect(route('central.login'));
    }

    public function test_the_audit_log_filters_and_searches(): void
    {
        $this->log([
            'tenant_id' => 'acme',
            'tenant_name' => 'Acme',
            'context' => ImpersonationContext::Tenant,
            'impersonator_type' => ImpersonatorType::TenantUser,
            'impersonator_name' => 'Ada Admin',
            'impersonator_email' => 'ada@acme.test',
            'target_name' => 'Bea Member',
            'target_email' => 'bea@acme.test',
            'started_at' => Carbon::parse('2026-11-01 00:00:00'),
            'ended_at' => Carbon::parse('2026-11-01 00:03:00'),
            'ended_reason' => ImpersonationEndReason::Stopped,
        ]);
        $this->log([
            'tenant_id' => 'acme',
            'tenant_name' => 'Acme',
            'context' => ImpersonationContext::Central,
            'impersonator_name' => 'Sam Support',
            'impersonator_email' => 'sam@platform.test',
            'target_name' => 'Zoe Target',
            'target_email' => 'zoe@acme.test',
            'started_at' => Carbon::parse('2026-11-02 00:00:00'),
            'ended_at' => null,
            'ended_reason' => null,
        ]);
        $this->log([
            'tenant_id' => 'globex',
            'tenant_name' => 'Globex',
            'context' => ImpersonationContext::Central,
            'impersonator_name' => 'Other Person',
            'impersonator_email' => 'other@platform.test',
            'target_name' => 'Globex User',
            'target_email' => 'user@globex.test',
            'started_at' => Carbon::parse('2026-11-03 00:00:00'),
            'ended_at' => Carbon::parse('2026-11-03 01:00:00'),
            'ended_reason' => ImpersonationEndReason::Expired,
        ]);
        $this->log([
            'tenant_id' => 'north',
            'tenant_name' => 'Northwind',
            'impersonator_name' => 'Pat',
            'impersonator_email' => 'pat@platform.test',
            'target_name' => 'Quinn',
            'target_email' => 'quinn@example.test',
            'started_at' => Carbon::parse('2026-11-04 00:00:00'),
            'ended_at' => Carbon::parse('2026-11-04 00:04:00'),
            'ended_reason' => ImpersonationEndReason::Stopped,
        ]);

        $admin = $this->admin(CentralRole::SuperAdmin);

        $this->actingAs($admin, 'central')
            ->get('http://platform.test/impersonations?tenant=acme')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.tenant', 'acme')
                ->where('logs.total', 2)
                ->where('logs.data.0.tenant_id', 'acme')
                ->where('logs.data.1.tenant_id', 'acme'));

        $this->actingAs($admin, 'central')
            ->get('http://platform.test/impersonations?context=tenant')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.context', 'tenant')
                ->where('logs.total', 1)
                ->where('logs.data.0.context', 'tenant')
                ->where('logs.data.0.impersonator_name', 'Ada Admin'));

        $this->actingAs($admin, 'central')
            ->get('http://platform.test/impersonations?status=open')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.status', 'open')
                ->where('logs.total', 1)
                ->where('logs.data.0.target_name', 'Zoe Target')
                ->where('logs.data.0.open', true));

        $this->actingAs($admin, 'central')
            ->get('http://platform.test/impersonations?status=ended')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.status', 'ended')
                ->where('logs.total', 3)
                ->where('logs.data', function ($rows) {
                    return collect($rows)->every(fn ($row) => $row['open'] === false);
                }));

        $this->actingAs($admin, 'central')
            ->get('http://platform.test/impersonations?search=ADA')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.search', 'ADA')
                ->where('logs.total', 1)
                ->where('logs.data.0.impersonator_email', 'ada@acme.test'));

        $this->actingAs($admin, 'central')
            ->get('http://platform.test/impersonations?search=zoe@acme.test')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('logs.total', 1)
                ->where('logs.data.0.target_name', 'Zoe Target'));

        $this->actingAs($admin, 'central')
            ->get('http://platform.test/impersonations?search=Globex')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('logs.total', 1)
                ->where('logs.data.0.target_name', 'Globex User'));

        $this->actingAs($admin, 'central')
            ->get('http://platform.test/impersonations?search=Northwind')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('logs.total', 0));

        $this->actingAs($admin, 'central')
            ->get('http://platform.test/impersonations?search=%')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('logs.total', 0));
    }

    public function test_the_audit_log_pages_the_newest_rows_and_keeps_the_query_string(): void
    {
        foreach (range(1, 21) as $number) {
            $this->log([
                'tenant_id' => 'acme',
                'tenant_name' => 'Acme',
                'context' => ImpersonationContext::Tenant,
                'impersonator_type' => ImpersonatorType::TenantUser,
                'impersonator_name' => 'Ada Admin',
                'impersonator_email' => 'ada@acme.test',
                'target_name' => sprintf('Member %02d', $number),
                'target_email' => sprintf('member%02d@acme.test', $number),
                'started_at' => Carbon::parse('2026-11-01 00:00:00')->addMinutes($number),
                'ended_at' => Carbon::parse('2026-11-01 00:00:00')->addMinutes($number + 3),
                'ended_reason' => ImpersonationEndReason::Stopped,
            ]);
        }

        $this->log([
            'tenant_id' => 'globex',
            'tenant_name' => 'Globex',
            'started_at' => Carbon::parse('2026-12-01 00:00:00'),
            'ended_at' => null,
            'ended_reason' => null,
        ]);

        $admin = $this->admin(CentralRole::SuperAdmin);
        $query = 'tenant=acme&context=tenant&status=ended&search=ada%40acme.test';

        $this->actingAs($admin, 'central')
            ->get('http://platform.test/impersonations?'.$query)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('logs.per_page', 20)
                ->where('logs.total', 21)
                ->where('logs.current_page', 1)
                ->has('logs.data', 20)
                ->where('logs.data.0.target_name', 'Member 21')
                ->where('logs.next_page_url', fn ($url) => is_string($url)
                    && str_contains($url, 'page=2')
                    && str_contains($url, 'tenant=acme')
                    && str_contains($url, 'context=tenant')
                    && str_contains($url, 'status=ended')
                    && str_contains($url, 'search=ada%40acme.test')));

        $this->actingAs($admin, 'central')
            ->get('http://platform.test/impersonations?'.$query.'&page=2')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('logs.current_page', 2)
                ->has('logs.data', 1)
                ->where('logs.data.0.target_name', 'Member 01')
                ->where('logs.prev_page_url', fn ($url) => is_string($url)
                    && str_contains($url, 'tenant=acme')
                    && str_contains($url, 'context=tenant')
                    && str_contains($url, 'status=ended')
                    && str_contains($url, 'search=ada%40acme.test')));
    }

    public function test_an_open_row_is_shown_as_open(): void
    {
        $this->log([
            'started_at' => Carbon::parse('2026-11-29 09:00:00'),
            'ended_at' => null,
            'ended_reason' => null,
        ]);
        $this->log([
            'started_at' => Carbon::parse('2026-11-29 08:00:00'),
            'ended_at' => Carbon::parse('2026-11-29 08:02:00'),
            'ended_reason' => ImpersonationEndReason::Expired,
        ]);

        $this->actingAs($this->admin(CentralRole::SuperAdmin), 'central')
            ->get('http://platform.test/impersonations')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('logs.data.0.open', true)
                ->where('logs.data.0.ended_at', null)
                ->where('logs.data.0.ended_label', 'Open')
                ->where('logs.data.0.ended_reason', null)
                ->where('logs.data.0.ended_reason_label', null)
                ->where('logs.data.0.duration', null)
                ->where('logs.data.1.open', false)
                ->where('logs.data.1.ended_reason', 'expired')
                ->where('logs.data.1.ended_reason_label', 'Expired')
                ->where('logs.data.1.duration', '2 minutes'));
    }

    public function test_there_is_no_route_to_change_or_delete_an_audit_row(): void
    {
        $admin = $this->admin(CentralRole::SuperAdmin);
        $log = $this->log();

        $this->actingAs($admin, 'central')
            ->post('http://platform.test/impersonations')
            ->assertMethodNotAllowed();

        $this->actingAs($admin, 'central')
            ->get('http://platform.test/impersonations/'.$log->id)
            ->assertNotFound();

        foreach (['put', 'patch', 'delete'] as $method) {
            $this->actingAs($admin, 'central')
                ->{$method}('http://platform.test/impersonations/'.$log->id)
                ->assertNotFound();
        }

        $fresh = $log->fresh();
        $this->assertNotNull($fresh);
        $this->assertSame(ImpersonationEndReason::Stopped, $fresh->ended_reason);
    }

    public function test_a_tenant_domain_cannot_reach_the_audit_log(): void
    {
        $this->createTenant('acme', 'acme.platform.test', [
            'email' => 'ada@acme.test',
        ]);

        $this->get('http://acme.platform.test/impersonations')->assertNotFound();
        $this->post('http://acme.platform.test/impersonations')->assertNotFound();
        $this->delete('http://acme.platform.test/impersonations/1')->assertNotFound();

        $this->post('http://acme.platform.test/login', [
            'email' => 'ada@acme.test',
            'password' => 'password',
        ])->assertRedirect(route('tenant.admin.dashboard'));

        $this->get('http://acme.platform.test/impersonations')->assertNotFound();
        $this->put('http://acme.platform.test/impersonations/1')->assertNotFound();
    }

    public function test_a_deleted_tenant_stays_on_the_audit_log(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');
        $tenant->update(['name' => 'Acme Industries']);

        $this->log([
            'tenant_id' => 'acme',
            'tenant_name' => 'Acme Industries',
            'target_name' => 'Bea',
            'target_email' => 'bea@acme.test',
        ]);

        $tenant->delete();

        $this->assertNull(Tenant::query()->find('acme'));

        $this->actingAs($this->admin(CentralRole::SuperAdmin), 'central')
            ->get('http://platform.test/impersonations')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('logs.total', 1)
                ->where('logs.data.0.tenant_id', 'acme')
                ->where('logs.data.0.tenant_name', 'Acme Industries')
                ->where('logs.data.0.target_name', 'Bea'));
    }

    public function test_only_a_super_admin_is_offered_the_audit_log(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');
        $super = $this->admin(CentralRole::SuperAdmin);
        $support = $this->admin(CentralRole::Support);

        $this->actingAs($super, 'central')
            ->get(route('central.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.abilities.auditLog', true));

        $this->actingAs($support, 'central')
            ->get(route('central.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.abilities.auditLog', false));

        $this->actingAs($super, 'central')
            ->get(route('central.tenants.show', $tenant))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('auditUrl', 'http://platform.test/impersonations?tenant=acme'));

        $this->actingAs($support, 'central')
            ->get(route('central.tenants.show', $tenant))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('auditUrl', null));
    }

    private function admin(CentralRole $role, string $name = 'Central Admin'): CentralAdmin
    {
        return CentralAdmin::factory()->create([
            'name' => $name,
            'role' => $role,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function log(array $overrides = []): ImpersonationLog
    {
        return ImpersonationLog::query()->create(array_merge([
            'tenant_id' => 'acme',
            'tenant_name' => 'Acme',
            'context' => ImpersonationContext::Central,
            'impersonator_type' => ImpersonatorType::CentralAdmin,
            'impersonator_id' => 1,
            'impersonator_name' => 'Sam Support',
            'impersonator_email' => 'sam@platform.test',
            'target_user_id' => '4',
            'target_name' => 'Bea',
            'target_email' => 'bea@acme.test',
            'target_role' => 'user',
            'started_at' => Carbon::parse('2026-11-29 10:00:00'),
            'ended_at' => Carbon::parse('2026-11-29 10:05:00'),
            'ended_reason' => ImpersonationEndReason::Stopped,
            'ip_address' => '203.0.113.10',
            'user_agent' => 'Test',
        ], $overrides));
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
}
