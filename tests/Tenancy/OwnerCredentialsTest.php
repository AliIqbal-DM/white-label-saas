<?php

namespace Tests\Tenancy;

use App\Actions\Users\DeleteUser;
use App\Actions\Users\UpdateUser;
use App\Enums\CentralRole;
use App\Enums\TenantRole;
use App\Enums\TenantStatus;
use App\Http\Requests\Central\TenantWizardRules;
use App\Jobs\ProvisionTenantJob;
use App\Models\AuditEvent;
use App\Models\CentralAdmin;
use App\Models\Tenant;
use App\Models\TenantAdminCredential;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use LogicException;
use RuntimeException;

class OwnerCredentialsTest extends TenantTestCase
{
    public function test_the_wizard_generates_a_password_and_keeps_it_out_of_the_queue(): void
    {
        Queue::fake();

        $this->tenantIds[] = 'credwiz';
        $typed = 'typed-secret-password';

        $this->assertArrayNotHasKey('admin.password', TenantWizardRules::adminRules());
        $this->assertStringNotContainsString(
            'id="admin-password"',
            (string) file_get_contents(resource_path('js/Pages/Central/Tenants/Create.jsx')),
        );

        $this->actingAs($this->admin(CentralRole::SuperAdmin), 'central')
            ->postJson(route('central.tenants.create.validate'), [
                'step' => 'admin',
                'admin' => [
                    'name' => 'Ada',
                    'email' => 'ada@cred.test',
                    'password' => $typed,
                    'password_confirmation' => 'different',
                ],
            ])
            ->assertNoContent();

        $this->actingAs($this->admin(CentralRole::SuperAdmin), 'central')
            ->post(route('central.tenants.store'), [
                'id' => 'credwiz',
                'name' => 'Cred Wiz',
                'domains' => [
                    ['type' => 'subdomain', 'label' => 'credwiz', 'is_primary' => true],
                ],
                'admin' => [
                    'name' => 'Ada',
                    'email' => 'ada@cred.test',
                    'password' => $typed,
                    'password_confirmation' => 'different',
                ],
            ])
            ->assertRedirect(route('central.tenants.show', 'credwiz'));

        $tenant = Tenant::query()->findOrFail('credwiz');
        $credential = $tenant->adminCredential;

        $this->assertNotNull($credential);
        $plain = $credential->password;
        $this->assertNotSame($typed, $plain);
        $this->assertTrue(Hash::check($plain, $tenant->provisioning['admin_password']));
        $this->assertStringNotContainsString($plain, (string) json_encode($tenant->provisioning));
        $this->assertStringNotContainsString($typed, (string) json_encode($tenant->provisioning));
        $this->assertNotSame($plain, $credential->getRawOriginal('password'));
        $this->assertStringNotContainsString($plain, (string) json_encode(session()->all()));

        Queue::assertPushed(ProvisionTenantJob::class, function (ProvisionTenantJob $job) use ($plain, $typed) {
            $payload = serialize($job);

            return $job->tenantId === 'credwiz'
                && ! str_contains($payload, $plain)
                && ! str_contains($payload, $typed);
        });

        (new ProvisionTenantJob('credwiz'))->handle();

        $tenant->refresh();
        $credential->refresh();

        $tenant->run(function () use ($plain, $credential) {
            $owner = User::query()->where('email', 'ada@cred.test')->firstOrFail();

            $this->assertTrue($owner->isOwner());
            $this->assertTrue(Hash::check($plain, $owner->password));
            $this->assertSame((string) $owner->id, $credential->user_id);
        });
    }

    public function test_the_owner_is_protected_and_another_admin_is_not(): void
    {
        $tenant = $this->createTenant('credown', 'credown.platform.test', [
            'name' => 'Ada Owner',
            'email' => 'ada@credown.test',
        ]);

        $ids = $tenant->run(function () {
            $owner = User::query()->where('email', 'ada@credown.test')->firstOrFail();
            $owner->is_owner = true;
            $owner->save();

            $actor = User::factory()->admin()->create([
                'name' => 'Bea Admin',
                'email' => 'bea@credown.test',
                'password' => 'password',
            ]);
            $other = User::factory()->admin()->create([
                'name' => 'Cam Admin',
                'email' => 'cam@credown.test',
                'password' => 'password',
            ]);

            return [
                'owner' => $owner->id,
                'actor' => $actor->id,
                'other' => $other->id,
            ];
        });

        $this->login('credown.platform.test', 'bea@credown.test');

        $this->get('http://credown.platform.test/admin/users')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tenant/Users/Index')
                ->where('users.data', function ($rows) {
                    $owner = collect($rows)->firstWhere('email', 'ada@credown.test');
                    $other = collect($rows)->firstWhere('email', 'cam@credown.test');

                    return $owner['is_owner'] === true
                        && $owner['canDelete'] === false
                        && $other['is_owner'] === false
                        && $other['canDelete'] === true;
                }));

        $this->get('http://credown.platform.test/admin/users/'.$ids['owner'].'/edit')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('user.is_owner', true)
                ->where('canDelete', false)
                ->where('canSetPassword', false)
                ->where('canImpersonate', false));

        $this->put('http://credown.platform.test/admin/users/'.$ids['owner'], [
            'name' => 'Ada Renamed',
            'email' => 'ada@credown.test',
            'role' => 'user',
        ])->assertSessionHasErrors([
            'role' => "The owner's role and email can't be changed.",
        ]);

        $this->put('http://credown.platform.test/admin/users/'.$ids['owner'], [
            'name' => 'Ada Renamed',
            'email' => 'moved@credown.test',
            'role' => 'admin',
        ])->assertSessionHasErrors([
            'email' => "The owner's role and email can't be changed.",
        ]);

        $this->put('http://credown.platform.test/admin/users/'.$ids['owner'].'/password', [
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])->assertForbidden();

        $this->delete('http://credown.platform.test/admin/users/'.$ids['owner'])
            ->assertForbidden();

        $this->post('http://credown.platform.test/admin/users/'.$ids['owner'].'/impersonate')
            ->assertForbidden();

        $this->put('http://credown.platform.test/admin/users/'.$ids['owner'], [
            'name' => 'Ada Renamed',
            'email' => 'ada@credown.test',
            'role' => 'admin',
        ])->assertRedirect('http://credown.platform.test/admin/users');

        $this->put('http://credown.platform.test/admin/users/'.$ids['other'], [
            'name' => 'Cam Moved',
            'email' => 'cam.moved@credown.test',
            'role' => 'user',
        ])->assertRedirect('http://credown.platform.test/admin/users');

        $this->put('http://credown.platform.test/admin/users/'.$ids['other'].'/password', [
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])->assertRedirect('http://credown.platform.test/admin/users/'.$ids['other'].'/edit');

        $this->delete('http://credown.platform.test/admin/users/'.$ids['other'])
            ->assertRedirect('http://credown.platform.test/admin/users');

        $tenant->run(function () use ($ids) {
            $owner = User::query()->findOrFail($ids['owner']);

            $this->assertSame('Ada Renamed', $owner->name);
            $this->assertSame('ada@credown.test', $owner->email);
            $this->assertTrue($owner->isAdmin());
            $this->assertTrue($owner->isOwner());
            $this->assertTrue(Hash::check('password', $owner->password));
            $this->assertNull(User::query()->find($ids['other']));

            try {
                app(UpdateUser::class)($owner, 'Ada', $owner->email, TenantRole::User);
                $this->fail('The owner demoted themselves.');
            } catch (ValidationException $exception) {
                $this->assertSame(
                    "The owner's role and email can't be changed.",
                    $exception->errors()['role'][0],
                );
            }

            try {
                app(DeleteUser::class)($owner, User::query()->findOrFail($ids['actor']));
                $this->fail('The owner was deleted.');
            } catch (AuthorizationException $exception) {
                $this->assertSame("The owner can't be deleted.", $exception->getMessage());
            }

            $this->assertNotNull(User::query()->find($ids['owner']));
        });
    }

    public function test_a_super_admin_can_reveal_the_password_and_it_is_audited(): void
    {
        [$tenant, $plain] = $this->tenantWithCredential('credrev', 'credrev.platform.test', 'ada@credrev.test');
        $admin = $this->admin(CentralRole::SuperAdmin);

        $this->actingAs($admin, 'central')
            ->get(route('central.tenants.show', $tenant))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('credentials.available', true)
                ->where('credentials.email', 'ada@credrev.test')
                ->where('credentials.login_url', $this->loginUrl('credrev.platform.test'))
                ->where('abilities.revealCredentials', true)
                ->missing('credentials.password'))
            ->assertDontSee($plain);

        $response = $this->actingAs($admin, 'central')
            ->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
            ->postJson(route('central.tenants.credentials.reveal', $tenant));

        $response->assertOk()
            ->assertJson(['password' => $plain]);
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        $this->assertDatabaseHas('audit_events', [
            'action' => 'credentials.revealed',
            'actor_type' => 'central_admin',
            'actor_id' => (string) $admin->id,
            'actor_name' => $admin->name,
            'actor_email' => $admin->email,
            'tenant_id' => 'credrev',
            'tenant_name' => 'credrev',
            'subject' => 'ada@credrev.test',
            'ip_address' => '203.0.113.9',
        ]);
    }

    public function test_support_and_a_tenant_session_cannot_reveal_the_password(): void
    {
        [$tenant, $plain] = $this->tenantWithCredential('credsup', 'credsup.platform.test', 'ada@credsup.test');

        $this->actingAs($this->admin(CentralRole::Support), 'central')
            ->get(route('central.tenants.show', $tenant))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('credentials.available', true)
                ->where('credentials.email', 'ada@credsup.test')
                ->where('abilities.revealCredentials', false)
                ->missing('credentials.password'))
            ->assertDontSee($plain);

        $this->actingAs($this->admin(CentralRole::Support), 'central')
            ->postJson(route('central.tenants.credentials.reveal', $tenant))
            ->assertForbidden()
            ->assertDontSee($plain);

        $this->flushSession();
        $this->app['auth']->forgetGuards();

        $this->post('http://credsup.platform.test/login', [
            'email' => 'ada@credsup.test',
            'password' => 'password',
        ])->assertRedirect(route('tenant.admin.dashboard'));

        if (tenancy()->initialized) {
            tenancy()->end();
        }

        $this->post('http://platform.test/tenants/credsup/credentials/reveal')
            ->assertRedirect(route('central.login'))
            ->assertDontSee($plain);

        $this->assertSame(0, AuditEvent::query()->count());
    }

    public function test_reveal_is_refused_when_the_tenant_is_not_active_or_has_no_credential(): void
    {
        [$tenant] = $this->tenantWithCredential('credno', 'credno.platform.test', 'ada@credno.test');
        $admin = $this->admin(CentralRole::SuperAdmin);

        $tenant->update(['status' => TenantStatus::Suspended]);

        $this->actingAs($admin, 'central')
            ->postJson(route('central.tenants.credentials.reveal', $tenant))
            ->assertForbidden();

        $tenant->update(['status' => TenantStatus::Active]);
        $tenant->adminCredential()->delete();

        $this->actingAs($admin, 'central')
            ->postJson(route('central.tenants.credentials.reveal', $tenant))
            ->assertForbidden();

        $this->assertSame(0, AuditEvent::query()->count());
    }

    public function test_a_failed_audit_write_does_not_return_the_password(): void
    {
        [$tenant, $plain] = $this->tenantWithCredential('credaud', 'credaud.platform.test', 'ada@credaud.test');

        AuditEvent::creating(function (): void {
            throw new RuntimeException('audit down');
        });

        try {
            $response = $this->actingAs($this->admin(CentralRole::SuperAdmin), 'central')
                ->postJson(route('central.tenants.credentials.reveal', $tenant));

            $response->assertStatus(500);
            $this->assertStringNotContainsString($plain, $response->getContent());
        } finally {
            AuditEvent::flushEventListeners();
            AuditEvent::clearBootedModels();
        }

        $this->assertSame(0, AuditEvent::query()->count());
    }

    public function test_the_owner_changing_their_password_removes_the_stored_copy(): void
    {
        [$tenant, $plain] = $this->tenantWithCredential('creduse', 'creduse.platform.test', 'ada@creduse.test');

        $this->login('creduse.platform.test', 'ada@creduse.test');

        $this->put('http://creduse.platform.test/admin/account/password', [
            'current_password' => 'password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])->assertRedirect();

        $this->assertNull($tenant->adminCredential()->first());

        $this->actingAs($this->admin(CentralRole::SuperAdmin), 'central')
            ->get(route('central.tenants.show', $tenant))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('credentials.available', false)
                ->where('credentials.email', null)
                ->where('abilities.resetCredentials', true))
            ->assertDontSee($plain);
    }

    public function test_reset_replaces_the_owner_password_only_when_the_copy_is_gone(): void
    {
        $tenant = $this->createTenant('credrst', 'credrst.platform.test', [
            'email' => 'ada@credrst.test',
        ]);
        $tenant->run(function () {
            $owner = User::query()->where('email', 'ada@credrst.test')->firstOrFail();
            $owner->is_owner = true;
            $owner->save();
        });

        TenantAdminCredential::query()->create([
            'tenant_id' => $tenant->id,
            'email' => 'ada@credrst.test',
            'password' => 'still-stored',
        ]);

        // Log in before any central request. The test process keeps one
        // session store, and the first request decides which database it
        // writes to. The owner's row has to land in the tenant database
        // so the reset can revoke it.
        $login = $this->post('http://credrst.platform.test/login', [
            'email' => 'ada@credrst.test',
            'password' => 'password',
        ]);
        $login->assertRedirect(route('tenant.admin.dashboard'));

        $sessionId = $login->getCookie(config('session.cookie'))->getValue();
        $tenant->run(function () use ($sessionId) {
            $this->assertDatabaseHas('sessions', ['id' => $sessionId]);
        });

        $this->flushSession();
        $this->app['auth']->forgetGuards();
        // The first request bound the session store to the tenant connection.
        // Drop it so the central request opens the central database.
        $this->app['session']->forgetDrivers();

        if (tenancy()->initialized) {
            tenancy()->end();
        }

        $admin = $this->admin(CentralRole::SuperAdmin);

        $this->actingAs($admin, 'central')
            ->post(route('central.tenants.credentials.reset', $tenant))
            ->assertForbidden();

        $this->assertSame('still-stored', $tenant->adminCredential()->firstOrFail()->password);

        $tenant->adminCredential()->delete();

        $this->actingAs($admin, 'central')
            ->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
            ->post(route('central.tenants.credentials.reset', $tenant))
            ->assertRedirect(route('central.tenants.show', $tenant))
            ->assertSessionHas('success', 'A new password was generated. Reveal it to share with the admin.');

        $credential = $tenant->adminCredential()->firstOrFail();
        $plain = $credential->password;

        $this->assertNotSame('password', $plain);
        $this->assertTrue($credential->isReadable());

        $tenant->run(function () use ($plain) {
            $owner = User::query()->where('email', 'ada@credrst.test')->firstOrFail();

            $this->assertTrue(Hash::check($plain, $owner->password));
            $this->assertFalse(Hash::check('password', $owner->password));
            $this->assertSame(0, $owner->getConnection()->table('sessions')->where('user_id', $owner->id)->count());
        });

        $this->app['session']->forgetDrivers();

        $this->replaySession($login)
            ->get('http://credrst.platform.test/admin')
            ->assertRedirect(route('tenant.login'));

        $this->post('http://credrst.platform.test/login', [
            'email' => 'ada@credrst.test',
            'password' => $plain,
        ])->assertRedirect(route('tenant.admin.dashboard'));

        if (tenancy()->initialized) {
            tenancy()->end();
        }

        $this->assertDatabaseHas('audit_events', [
            'action' => 'credentials.reset',
            'actor_email' => $admin->email,
            'tenant_id' => 'credrst',
            'subject' => 'ada@credrst.test',
            'ip_address' => '203.0.113.10',
        ]);
    }

    public function test_a_corrupt_credential_shows_as_no_longer_available(): void
    {
        [$tenant] = $this->tenantWithCredential('credbad', 'credbad.platform.test', 'ada@credbad.test');

        TenantAdminCredential::query()
            ->where('tenant_id', $tenant->id)
            ->update(['password' => 'not-encrypted']);

        $this->actingAs($this->admin(CentralRole::SuperAdmin), 'central')
            ->get(route('central.tenants.show', $tenant))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('credentials.available', false)
                ->where('abilities.revealCredentials', false)
                ->where('abilities.resetCredentials', true));
    }

    public function test_an_audit_event_cannot_be_updated_or_deleted(): void
    {
        $event = AuditEvent::query()->create([
            'action' => 'credentials.revealed',
            'actor_type' => 'central_admin',
            'actor_id' => '1',
            'actor_name' => 'Platform Admin',
            'actor_email' => 'admin@platform.test',
            'tenant_id' => 'acme',
            'tenant_name' => 'Acme',
            'subject' => 'ada@acme.test',
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
        ]);

        try {
            $event->action = 'credentials.reset';
            $event->save();
            $this->fail('An audit event was updated.');
        } catch (LogicException $exception) {
            $this->assertSame('An audit event cannot be changed.', $exception->getMessage());
        }

        $this->assertSame('credentials.revealed', $event->refresh()->action);

        try {
            $event->delete();
            $this->fail('An audit event was deleted.');
        } catch (LogicException $exception) {
            $this->assertSame('An audit event cannot be deleted.', $exception->getMessage());
        }

        $this->assertNotNull(AuditEvent::query()->find($event->id));
    }

    public function test_the_audit_page_lists_credential_access_for_a_super_admin(): void
    {
        AuditEvent::query()->create([
            'action' => 'credentials.reset',
            'actor_type' => 'central_admin',
            'actor_id' => '4',
            'actor_name' => 'Platform Admin',
            'actor_email' => 'admin@platform.test',
            'tenant_id' => 'globex',
            'tenant_name' => 'Globex',
            'subject' => 'admin@globex.test',
            'ip_address' => '198.51.100.4',
            'user_agent' => null,
            'created_at' => now()->subMinute(),
        ]);
        AuditEvent::query()->create([
            'action' => 'credentials.revealed',
            'actor_type' => 'central_admin',
            'actor_id' => '4',
            'actor_name' => 'Platform Admin',
            'actor_email' => 'admin@platform.test',
            'tenant_id' => 'acme',
            'tenant_name' => 'Acme',
            'subject' => 'ada@acme.test',
            'ip_address' => '198.51.100.8',
            'user_agent' => null,
            'created_at' => now(),
        ]);

        $this->actingAs($this->admin(CentralRole::Support), 'central')
            ->get(route('central.audit-events.index'))
            ->assertForbidden();

        $this->actingAs($this->admin(CentralRole::SuperAdmin), 'central')
            ->get(route('central.audit-events.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Central/Audit/Credentials')
                ->where('events.data.0.action', 'credentials.revealed')
                ->where('events.data.0.action_label', 'Revealed')
                ->where('events.data.0.tenant_name', 'Acme')
                ->where('events.data.0.actor_email', 'admin@platform.test')
                ->where('events.data.1.action', 'credentials.reset')
                ->where('events.data.1.action_label', 'Reset')
                ->where('events.per_page', 20));
    }

    /**
     * @return array{0: Tenant, 1: string}
     */
    private function tenantWithCredential(string $id, string $domain, string $email): array
    {
        $tenant = $this->createTenant($id, $domain, [
            'email' => $email,
        ]);

        $userId = $tenant->run(function () use ($email) {
            $owner = User::query()->where('email', $email)->firstOrFail();
            $owner->is_owner = true;
            $owner->save();

            return $owner->id;
        });

        $plain = 'credential-plain-password';

        TenantAdminCredential::query()->create([
            'tenant_id' => $tenant->id,
            'user_id' => (string) $userId,
            'email' => $email,
            'password' => $plain,
        ]);

        return [$tenant, $plain];
    }

    private function loginUrl(string $domain): string
    {
        $scheme = parse_url((string) config('app.url'), PHP_URL_SCHEME);

        return $scheme.'://'.$domain.'/login';
    }

    private function login(string $domain, string $email, string $password = 'password'): void
    {
        $this->post('http://'.$domain.'/login', [
            'email' => $email,
            'password' => $password,
        ])->assertRedirect($this->tenantAreaHome($domain, $email));
    }

    private function admin(CentralRole $role): CentralAdmin
    {
        return CentralAdmin::factory()->create([
            'role' => $role,
        ]);
    }
}
