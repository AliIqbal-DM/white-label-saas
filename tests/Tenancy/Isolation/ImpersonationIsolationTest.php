<?php

namespace Tests\Tenancy\Isolation;

use App\Enums\CentralRole;
use App\Enums\ImpersonationContext;
use App\Enums\ImpersonatorType;
use App\Models\CentralAdmin;
use App\Models\ImpersonationLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Stancl\Tenancy\Database\Models\ImpersonationToken;

class ImpersonationIsolationTest extends IsolationTestCase
{
    public function test_a_token_logs_in_that_user_on_that_tenant_and_is_rejected_elsewhere(): void
    {
        $this->tenants();

        $adaId = $this->userId($this->acme, 'ada@acme.test');
        $gusId = $this->userId($this->globex, 'gus@globex.test');
        $this->assertSame($adaId, $gusId);

        $admin = CentralAdmin::factory()->create([
            'name' => 'Sam Support',
            'email' => 'sam@platform.test',
            'role' => CentralRole::Support,
        ]);
        $url = $this->impersonationUrl($admin, $this->acme, $adaId);
        $token = basename((string) parse_url($url, PHP_URL_PATH));
        $globexUrl = str_replace('acme.platform.test', 'globex.platform.test', $url);

        $this->get($globexUrl)->assertForbidden();
        $this->assertGuest('tenant');
        $this->assertDatabaseHas('tenant_user_impersonation_tokens', ['token' => $token], $this->centralConnection());

        $this->get('http://globex.platform.test/admin')
            ->assertRedirect(route('tenant.login'));

        $this->globex->run(function () use ($gusId) {
            $this->assertSame('Gus Admin', User::query()->findOrFail($gusId)->name);
        });

        $redeem = $this->get($url);
        $redeem->assertRedirect('http://acme.platform.test');

        $this->replaySession($redeem)
            ->get('http://acme.platform.test/admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.email', 'ada@acme.test')
                ->where('auth.user.name', 'Ada Admin'));

        $this->leaveTenant();

        $this->get($url)->assertNotFound();
        $this->assertGuest('tenant');
        $this->assertDatabaseCount('tenant_user_impersonation_tokens', 0, $this->centralConnection());
    }

    public function test_a_token_is_refused_after_sixty_seconds(): void
    {
        $this->tenants();

        $admin = CentralAdmin::factory()->create([
            'role' => CentralRole::SuperAdmin,
        ]);
        $userId = $this->userId($this->acme, 'bea@acme.test');
        $url = $this->impersonationUrl($admin, $this->acme, $userId);
        $token = basename((string) parse_url($url, PHP_URL_PATH));

        ImpersonationToken::query()->whereKey($token)->update([
            'created_at' => now()->subSeconds(61),
        ]);

        $this->get($url)->assertForbidden();
        $this->assertGuest('tenant');

        $globexUrl = str_replace('acme.platform.test', 'globex.platform.test', $url);
        $this->get($globexUrl)->assertForbidden();
        $this->assertGuest('tenant');

        $this->assertDatabaseHas('tenant_user_impersonation_tokens', ['token' => $token], $this->centralConnection());
    }

    public function test_the_same_user_id_follows_the_tokens_tenant(): void
    {
        $this->tenants();

        $adaId = $this->userId($this->acme, 'ada@acme.test');
        $gusId = $this->userId($this->globex, 'gus@globex.test');
        $this->assertSame($adaId, $gusId);

        $admin = CentralAdmin::factory()->create([
            'name' => 'Sam Support',
            'role' => CentralRole::Support,
        ]);

        $acmeUrl = $this->impersonationUrl($admin, $this->acme, $adaId);
        $globexUrl = $this->impersonationUrl($admin, $this->globex, $gusId);
        $acmeToken = basename((string) parse_url($acmeUrl, PHP_URL_PATH));
        $globexToken = basename((string) parse_url($globexUrl, PHP_URL_PATH));

        $this->get(str_replace('acme.platform.test', 'globex.platform.test', $acmeUrl))->assertForbidden();
        $this->assertGuest('tenant');
        $this->assertDatabaseHas('tenant_user_impersonation_tokens', ['token' => $acmeToken], $this->centralConnection());

        $acme = $this->get($acmeUrl);
        $acme->assertRedirect('http://acme.platform.test');

        $this->replaySession($acme)
            ->get('http://acme.platform.test/admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('auth.user.email', 'ada@acme.test'));

        $this->leaveTenant();

        $this->get(str_replace('globex.platform.test', 'acme.platform.test', $globexUrl))->assertForbidden();
        $this->assertDatabaseHas('tenant_user_impersonation_tokens', ['token' => $globexToken], $this->centralConnection());

        $this->leaveTenant();

        $globex = $this->get($globexUrl);
        $globex->assertRedirect('http://globex.platform.test');

        $this->replaySession($globex)
            ->get('http://globex.platform.test/admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.email', 'gus@globex.test')
                ->where('auth.user.name', 'Gus Admin'));

        $this->replaySession($globex)
            ->get('http://acme.platform.test/admin')
            ->assertRedirect(route('tenant.login'));
    }

    public function test_a_tenant_admin_cannot_impersonate_another_tenant_an_admin_or_nest(): void
    {
        $this->tenants();

        $onlyGlobexId = $this->globex->run(function () {
            return (int) User::factory()->user()->create([
                'name' => 'Globex Only',
                'email' => 'only@globex.test',
            ])->id;
        });
        $adaId = $this->userId($this->acme, 'ada@acme.test');
        $beaId = $this->userId($this->acme, 'bea@acme.test');
        $this->assertNull($this->acme->run(fn () => User::query()->find($onlyGlobexId)));

        $login = $this->login('acme.platform.test', 'ada@acme.test');

        $this->replaySession($login)
            ->post('http://acme.platform.test/admin/users/'.$onlyGlobexId.'/impersonate')
            ->assertNotFound();

        $this->replaySession($login)
            ->post('http://acme.platform.test/admin/users/'.$adaId.'/impersonate')
            ->assertForbidden();

        $this->replaySession($login)
            ->get('http://acme.platform.test/admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('auth.user.email', 'ada@acme.test'));

        $started = $this->replaySession($login)
            ->post('http://acme.platform.test/admin/users/'.$beaId.'/impersonate');

        $started->assertRedirect('http://acme.platform.test/app');

        $this->replaySession($started)
            ->post('http://acme.platform.test/admin/users/'.$adaId.'/impersonate')
            ->assertForbidden();

        $this->replaySession($started)
            ->get('http://acme.platform.test/app')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('auth.user.email', 'bea@acme.test'));

        $this->globex->run(function () use ($onlyGlobexId) {
            $this->assertSame('Globex Only', User::query()->findOrFail($onlyGlobexId)->name);
        });
    }

    public function test_audit_rows_record_the_tenant_and_who_impersonated_whom(): void
    {
        $this->tenants();
        $this->acme->update(['name' => 'Acme Incorporated']);
        $this->globex->update(['name' => 'Globex Incorporated']);

        $beaId = $this->userId($this->acme, 'bea@acme.test');
        $gusId = $this->userId($this->globex, 'gus@globex.test');
        $adaId = $this->userId($this->acme, 'ada@acme.test');

        $login = $this->login('acme.platform.test', 'ada@acme.test');

        $this->replaySession($login)
            ->post('http://acme.platform.test/admin/users/'.$beaId.'/impersonate')
            ->assertRedirect('http://acme.platform.test/app');

        $central = CentralAdmin::factory()->create([
            'name' => 'Sam Support',
            'email' => 'sam@platform.test',
            'role' => CentralRole::Support,
        ]);
        $url = $this->impersonationUrl($central, $this->globex, $gusId);
        $this->get($url)->assertRedirect('http://globex.platform.test');

        $this->leaveTenant();

        $this->assertSame(2, ImpersonationLog::query()->count());

        $tenantLog = ImpersonationLog::query()->where('context', ImpersonationContext::Tenant)->firstOrFail();
        $this->assertSame('acme', $tenantLog->tenant_id);
        $this->assertSame('Acme Incorporated', $tenantLog->tenant_name);
        $this->assertSame(ImpersonatorType::TenantUser, $tenantLog->impersonator_type);
        $this->assertSame($adaId, $tenantLog->impersonator_id);
        $this->assertSame('Ada Admin', $tenantLog->impersonator_name);
        $this->assertSame('ada@acme.test', $tenantLog->impersonator_email);
        $this->assertSame((string) $beaId, $tenantLog->target_user_id);
        $this->assertSame('Bea', $tenantLog->target_name);
        $this->assertSame('bea@acme.test', $tenantLog->target_email);

        $centralLog = ImpersonationLog::query()->where('context', ImpersonationContext::Central)->firstOrFail();
        $this->assertSame('globex', $centralLog->tenant_id);
        $this->assertSame('Globex Incorporated', $centralLog->tenant_name);
        $this->assertSame(ImpersonatorType::CentralAdmin, $centralLog->impersonator_type);
        $this->assertSame($central->id, $centralLog->impersonator_id);
        $this->assertSame('Sam Support', $centralLog->impersonator_name);
        $this->assertSame('sam@platform.test', $centralLog->impersonator_email);
        $this->assertSame((string) $gusId, $centralLog->target_user_id);
        $this->assertSame('Gus Admin', $centralLog->target_name);
        $this->assertSame('gus@globex.test', $centralLog->target_email);
        $this->assertSame(1, $centralLog->depth);
        $this->assertNull($centralLog->parent_log_id);
        $this->assertSame('Sam Support', $centralLog->real_actor_name);

        $this->assertSame(0, DB::connection($this->centralConnection())->table('impersonation_logs')->where('tenant_id', 'acme')->where('target_email', 'gina@globex.test')->count());
    }
}
