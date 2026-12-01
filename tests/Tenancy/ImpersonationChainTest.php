<?php

namespace Tests\Tenancy;

use App\Enums\CentralRole;
use App\Enums\ImpersonationEndReason;
use App\Enums\ImpersonatorType;
use App\Models\CentralAdmin;
use App\Models\ImpersonationLog;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Impersonation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;

class ImpersonationChainTest extends TenantTestCase
{
    public function test_a_hand_made_token_for_a_non_owner_is_refused_and_deleted(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'name' => 'Acme Admin',
            'email' => 'owner@acme.test',
        ]);
        $this->markOwner($tenant);
        $memberId = (int) $tenant->run(function () {
            return User::factory()->user()->create([
                'name' => 'Jane',
                'email' => 'jane@acme.test',
            ])->id;
        });
        $admin = CentralAdmin::factory()->create([
            'role' => CentralRole::SuperAdmin,
        ]);

        if (tenancy()->initialized) {
            tenancy()->end();
        }

        $token = tenancy()->impersonate($tenant, (string) $memberId, '/', 'tenant');
        $token->impersonator_type = 'central_admin';
        $token->impersonator_id = $admin->id;
        $token->save();

        $this->get('http://acme.platform.test/impersonate/'.$token->token)
            ->assertForbidden();

        $this->assertGuest('tenant');
        $this->assertDatabaseMissing('tenant_user_impersonation_tokens', [
            'token' => $token->token,
        ], $this->centralConnection());
    }

    public function test_an_owner_token_is_refused_on_another_tenants_domain(): void
    {
        $acme = $this->createTenant('acme', 'acme.platform.test', [
            'email' => 'owner@acme.test',
        ]);
        $this->createTenant('globex', 'globex.platform.test', [
            'email' => 'gus@globex.test',
        ]);
        $admin = CentralAdmin::factory()->create([
            'role' => CentralRole::Support,
        ]);
        $url = $this->ownerUrl($admin, $acme);
        $token = basename((string) parse_url($url, PHP_URL_PATH));

        $this->get(str_replace('acme.platform.test', 'globex.platform.test', $url))
            ->assertForbidden();

        $this->assertGuest('tenant');
        $this->assertDatabaseHas('tenant_user_impersonation_tokens', [
            'token' => $token,
        ], $this->centralConnection());
    }

    public function test_the_policy_allows_one_extra_hop_and_push_stops_at_two(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        $tenant->run(function () {
            $owner = User::factory()->admin()->create([
                'name' => 'Acme Admin',
                'email' => 'owner@acme.test',
            ]);
            $owner->is_owner = true;
            $owner->save();
            $member = User::factory()->user()->create([
                'name' => 'Jane',
                'email' => 'jane@acme.test',
            ]);
            $otherAdmin = User::factory()->admin()->create([
                'name' => 'Cam',
                'email' => 'cam@acme.test',
            ]);

            $request = Request::create('http://acme.platform.test/', 'GET');
            $session = $this->app['session']->driver('database');
            $session->start();
            $request->setLaravelSession($session);
            $this->app->instance('request', $request);

            $this->assertTrue($owner->can('impersonate', $member));
            $this->assertFalse($owner->can('impersonate', $otherAdmin));
            $this->assertFalse($owner->can('impersonate', $owner));

            Impersonation::push($this->frame('central', (string) $owner->getKey(), 'Acme Admin'));

            $this->assertTrue($owner->can('impersonate', $member));
            $this->assertFalse($owner->can('impersonate', $otherAdmin));
            $this->assertFalse($owner->can('impersonate', $owner));

            Impersonation::push($this->frame('tenant', (string) $member->getKey(), 'Jane'));

            $this->assertFalse($owner->can('impersonate', $member));
            $this->assertFalse($member->can('impersonate', $owner));
            $this->assertSame(2, Impersonation::depth());

            try {
                Impersonation::push($this->frame('tenant', (string) $member->getKey(), 'Jane'));
                $this->fail('A third frame was accepted.');
            } catch (RuntimeException $exception) {
                $this->assertSame('An impersonation stack cannot be deeper than 2.', $exception->getMessage());
            }

            $this->assertSame(2, Impersonation::depth());
        });
    }

    public function test_central_then_owner_then_user_unwinds_one_stop_at_a_time(): void
    {
        [$tenant, $sami, $ownerId, $janeId, $camId, $asJane] = $this->chain();

        $this->replaySession($asJane)
            ->post('http://acme.platform.test/admin/users/'.$camId.'/impersonate')
            ->assertForbidden();

        $this->replaySession($asJane)
            ->put('http://acme.platform.test/app/account/password', [
                'current_password' => 'password',
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ])
            ->assertForbidden()
            ->assertSessionHas('error', 'You cannot change a password while impersonating.');

        $this->replaySession($asJane)
            ->put('http://acme.platform.test/app/account/profile', [
                'name' => 'Jane',
                'email' => 'jane.changed@acme.test',
                'current_password' => 'password',
            ])
            ->assertForbidden()
            ->assertSessionHas('error', 'You cannot change an email address while impersonating.');

        $tenant->run(function () use ($janeId) {
            $jane = User::query()->findOrFail($janeId);
            $this->assertSame('jane@acme.test', $jane->email);
            $this->assertTrue(Hash::check('password', $jane->password));
        });

        $this->assertCount(2, $this->stack($tenant, $asJane));

        $this->travel(1)->minutes();

        $backToOwner = $this->replaySession($asJane)
            ->post('http://acme.platform.test/impersonation/stop');

        $backToOwner->assertRedirect('http://acme.platform.test/admin/users');
        $this->assertCount(1, $this->stack($tenant, $backToOwner));

        $this->replaySession($backToOwner)
            ->get('http://acme.platform.test/admin/users')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.email', 'owner@acme.test')
                ->where('impersonation.chain', [
                    ['name' => 'Sami', 'kind' => 'central'],
                    ['name' => 'Acme Admin', 'kind' => 'owner'],
                ])
                ->where('impersonation.canStop', true)
                ->where('impersonation.stopLabel', 'Back to central admin'));

        $child = ImpersonationLog::query()->where('depth', 2)->firstOrFail();
        $parent = ImpersonationLog::query()->where('depth', 1)->firstOrFail();
        $this->assertSame(ImpersonationEndReason::Stopped, $child->ended_reason);
        $this->assertNotNull($child->ended_at);
        $this->assertNull($parent->ended_at);
        $this->assertSame($parent->id, $child->parent_log_id);
        $this->assertSame($sami->id, $child->real_actor_id);
        $this->assertSame('Sami', $child->real_actor_name);
        $this->assertSame('sami@platform.test', $child->real_actor_email);
        $this->assertSame(ImpersonatorType::CentralAdmin, $child->real_actor_type);
        $this->assertSame($ownerId, $child->impersonator_id);
        $this->assertSame('Acme Admin', $child->impersonator_name);
        $this->assertSame((string) $janeId, $child->target_user_id);

        $this->travel(1)->minutes();

        $backToCentral = $this->replaySession($backToOwner)
            ->post('http://acme.platform.test/impersonation/stop');

        $backToCentral->assertRedirect(central_url('/tenants/acme'));
        $backToCentral->assertSessionMissing('impersonation_stack');
        $this->assertGuest('tenant');

        $parent->refresh();
        $child->refresh();
        $this->assertSame(ImpersonationEndReason::Stopped, $parent->ended_reason);
        $this->assertNotNull($parent->ended_at);
        $this->assertTrue($parent->ended_at->greaterThan($child->ended_at));
        $this->assertSame($sami->id, $parent->real_actor_id);
        $this->assertNull($parent->parent_log_id);

        if (tenancy()->initialized) {
            tenancy()->end();
        }

        $this->discardSession();

        $this->actingAs($sami, 'central')
            ->get('http://platform.test/impersonations')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('logs.data.0.depth', 2)
                ->where('logs.data.0.via', '↳ via Sami (central)')
                ->where('logs.data.0.real_actor_name', 'Sami')
                ->where('logs.data.0.impersonator_name', 'Acme Admin')
                ->where('logs.data.1.depth', 1)
                ->where('logs.data.1.parent_log_id', null)
                ->where('logs.data.1.via', null)
                ->where('logs.data.1.real_actor_name', 'Sami'));
    }

    public function test_the_impersonated_owner_cannot_delete_or_demote_themselves(): void
    {
        [, , $ownerId, , , , $asOwner] = $this->chain(false);

        $this->replaySession($asOwner)
            ->delete('http://acme.platform.test/admin/users/'.$ownerId)
            ->assertForbidden();

        $this->replaySession($asOwner)
            ->put('http://acme.platform.test/admin/users/'.$ownerId, [
                'name' => 'Acme Admin',
                'email' => 'owner@acme.test',
                'role' => 'user',
            ])
            ->assertSessionHasErrors([
                'role' => "The owner's role and email can't be changed.",
            ]);
    }

    public function test_logout_at_depth_two_ends_both_rows(): void
    {
        [$tenant, , , , , $asJane] = $this->chain();

        $logout = $this->replaySession($asJane)
            ->post('http://acme.platform.test/logout');

        $logout->assertRedirect('http://acme.platform.test/login');
        $logout->assertSessionMissing('impersonation_stack');
        $this->assertGuest('tenant');
        $this->assertSame(2, ImpersonationLog::query()->count());
        $this->assertSame(
            2,
            ImpersonationLog::query()->where('ended_reason', ImpersonationEndReason::LoggedOut)->count(),
        );

        $this->replaySession($logout)
            ->get('http://acme.platform.test/admin')
            ->assertRedirect(route('tenant.login'));
    }

    public function test_expiry_is_measured_from_the_root_and_ends_both_rows(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'name' => 'Acme Admin',
            'email' => 'owner@acme.test',
        ]);
        $janeId = $this->member($tenant);
        $sami = $this->sami();
        $asOwner = $this->redeem($sami, $tenant);

        $this->travel(50)->minutes();

        $asJane = $this->replaySession($asOwner)
            ->post('http://acme.platform.test/admin/users/'.$janeId.'/impersonate')
            ->assertRedirect('http://acme.platform.test/app');

        $this->travel(11)->minutes();

        $expired = $this->replaySession($asJane)
            ->get('http://acme.platform.test/app');

        $expired->assertRedirect(central_url('/tenants/acme'));
        $expired->assertSessionMissing('impersonation_stack');
        $this->assertGuest('tenant');
        $this->assertSame(
            2,
            ImpersonationLog::query()->where('ended_reason', ImpersonationEndReason::Expired)->count(),
        );
    }

    public function test_banner_props_for_a_normal_admin_impersonation(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'name' => 'Acme Admin',
            'email' => 'owner@acme.test',
        ]);
        $this->markOwner($tenant);
        $tenant->run(function () {
            User::factory()->admin()->create([
                'name' => 'Cam Admin',
                'email' => 'cam@acme.test',
            ]);
        });
        $janeId = $this->member($tenant);
        $this->discardSession();

        $login = $this->post('http://acme.platform.test/login', [
            'email' => 'cam@acme.test',
            'password' => 'password',
        ]);

        $started = $this->replaySession($login)
            ->post('http://acme.platform.test/admin/users/'.$janeId.'/impersonate')
            ->assertRedirect('http://acme.platform.test/app');

        $this->replaySession($started)
            ->get('http://acme.platform.test/app')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('impersonation.chain', [
                    ['name' => 'Cam Admin', 'kind' => 'admin'],
                    ['name' => 'Jane', 'kind' => 'user'],
                ])
                ->where('impersonation.canStop', true)
                ->where('impersonation.stopLabel', 'Back to Cam Admin'));
    }

    /**
     * @return array{0: Tenant, 1: CentralAdmin, 2: int, 3: int, 4: int, 5: TestResponse, 6?: TestResponse}
     */
    private function chain(bool $throughUser = true): array
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'name' => 'Acme Admin',
            'email' => 'owner@acme.test',
        ]);
        $ids = $tenant->run(function () {
            $jane = User::factory()->user()->create([
                'name' => 'Jane',
                'email' => 'jane@acme.test',
                'password' => 'password',
            ]);
            $cam = User::factory()->admin()->create([
                'name' => 'Cam',
                'email' => 'cam@acme.test',
            ]);

            return [
                'owner' => (int) User::query()->where('email', 'owner@acme.test')->value('id'),
                'jane' => (int) $jane->id,
                'cam' => (int) $cam->id,
            ];
        });
        $sami = $this->sami(CentralRole::SuperAdmin);
        $asOwner = $this->redeem($sami, $tenant);

        $this->replaySession($asOwner)
            ->get('http://acme.platform.test/admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.email', 'owner@acme.test')
                ->where('impersonation.chain', [
                    ['name' => 'Sami', 'kind' => 'central'],
                    ['name' => 'Acme Admin', 'kind' => 'owner'],
                ])
                ->where('impersonation.canStop', true)
                ->where('impersonation.stopLabel', 'Back to central admin'));

        $this->replaySession($asOwner)
            ->post('http://acme.platform.test/admin/users/'.$ids['cam'].'/impersonate')
            ->assertForbidden();

        $this->replaySession($asOwner)
            ->post('http://acme.platform.test/admin/users/'.$ids['owner'].'/impersonate')
            ->assertForbidden();

        if (! $throughUser) {
            return [$tenant, $sami, $ids['owner'], $ids['jane'], $ids['cam'], $asOwner, $asOwner];
        }

        $asJane = $this->replaySession($asOwner)
            ->post('http://acme.platform.test/admin/users/'.$ids['jane'].'/impersonate')
            ->assertRedirect('http://acme.platform.test/app');

        $this->replaySession($asJane)
            ->get('http://acme.platform.test/app')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.email', 'jane@acme.test')
                ->where('impersonation.chain', [
                    ['name' => 'Sami', 'kind' => 'central'],
                    ['name' => 'Acme Admin', 'kind' => 'owner'],
                    ['name' => 'Jane', 'kind' => 'user'],
                ])
                ->where('impersonation.canStop', true)
                ->where('impersonation.stopLabel', 'Back to Acme Admin'));

        $this->assertSame(2, ImpersonationLog::query()->count());

        return [$tenant, $sami, $ids['owner'], $ids['jane'], $ids['cam'], $asJane, $asOwner];
    }

    private function sami(CentralRole $role = CentralRole::SuperAdmin): CentralAdmin
    {
        return CentralAdmin::factory()->create([
            'name' => 'Sami',
            'email' => 'sami@platform.test',
            'role' => $role,
        ]);
    }

    private function member(Tenant $tenant): int
    {
        return (int) $tenant->run(function () {
            return User::factory()->user()->create([
                'name' => 'Jane',
                'email' => 'jane@acme.test',
                'password' => 'password',
            ])->id;
        });
    }

    private function ownerUrl(CentralAdmin $admin, Tenant $tenant): string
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

        return $url;
    }

    private function redeem(CentralAdmin $admin, Tenant $tenant): TestResponse
    {
        $this->discardSession();

        return $this->get($this->ownerUrl($admin, $tenant))
            ->assertRedirect('http://acme.platform.test');
    }

    /**
     * @return array<string, mixed>
     */
    private function frame(string $context, string $targetId, string $targetName): array
    {
        return [
            'impersonator_type' => $context === 'central' ? 'central_admin' : 'tenant_user',
            'impersonator_id' => 1,
            'impersonator_name' => 'Sami',
            'impersonator_email' => 'sami@platform.test',
            'target_user_id' => $targetId,
            'target_name' => $targetName,
            'context' => $context,
            'started_at' => now()->toIso8601String(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function stack(Tenant $tenant, TestResponse $response): array
    {
        $sessionId = $response->getCookie(config('session.cookie'))->getValue();

        $payload = $tenant->run(function () use ($sessionId) {
            return DB::table('sessions')->where('id', $sessionId)->value('payload');
        });

        $this->assertIsString($payload);

        $data = unserialize(base64_decode($payload));
        $this->assertIsArray($data['impersonation_stack'] ?? null);

        return $data['impersonation_stack'];
    }

    private function discardSession(): void
    {
        $this->app['auth']->forgetGuards();

        if (tenancy()->initialized) {
            tenancy()->end();
        }

        if ($this->app->resolved('session')) {
            $this->app->make('session')->forgetDrivers();
        }

        $this->app->forgetInstance('session.store');
        $this->app->forgetInstance('redirect');
    }

    private function centralConnection(): string
    {
        return (string) config('tenancy.database.central_connection');
    }
}
