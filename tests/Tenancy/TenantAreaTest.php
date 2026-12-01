<?php

namespace Tests\Tenancy;

use App\Actions\Contacts\CreateContact;
use App\Enums\CentralRole;
use App\Enums\ImportStatus;
use App\Models\CentralAdmin;
use App\Models\Contact;
use App\Models\ContactImport;
use App\Models\Tenant;
use App\Models\TenantSettings;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

class TenantAreaTest extends TenantTestCase
{
    public function test_each_role_lands_in_its_own_area_and_the_root_follows(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'name' => 'Ada',
            'email' => 'ada@acme.test',
        ]);

        $tenant->run(function () {
            User::factory()->user()->create([
                'name' => 'Bea',
                'email' => 'bea@acme.test',
                'password' => 'password',
            ]);
        });

        $this->get('http://acme.platform.test/')
            ->assertRedirect(route('tenant.login'));

        $this->get('http://acme.platform.test/login')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('area', null));

        $admin = $this->post('http://acme.platform.test/login', [
            'email' => 'ada@acme.test',
            'password' => 'password',
        ]);
        $admin->assertRedirect('http://acme.platform.test/admin');

        $this->replaySession($admin)
            ->get('http://acme.platform.test/')
            ->assertRedirect('http://acme.platform.test/admin');

        $this->replaySession($admin)
            ->get('http://acme.platform.test/admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tenant/Admin/Dashboard')
                ->where('area', 'admin')
                ->where('userCount', 2)
                ->where('adminCount', 1)
                ->has('recentImports', 4));

        $this->post('http://acme.platform.test/logout');
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        $user = $this->post('http://acme.platform.test/login', [
            'email' => 'bea@acme.test',
            'password' => 'password',
        ]);
        $user->assertRedirect('http://acme.platform.test/app');

        $this->replaySession($user)
            ->get('http://acme.platform.test/')
            ->assertRedirect('http://acme.platform.test/app');

        $this->replaySession($user)
            ->get('http://acme.platform.test/app')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tenant/App/Dashboard')
                ->where('area', 'app')
                ->where('myContactCount', 0)
                ->where('sharedWithMeCount', 0)
                ->has('recentImports', 0));
    }

    public function test_an_intended_url_in_the_other_area_is_ignored(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'email' => 'ada@acme.test',
        ]);
        $tenant->run(function () {
            User::factory()->user()->create([
                'email' => 'bea@acme.test',
                'password' => 'password',
            ]);
        });

        $this->get('http://acme.platform.test/admin/contacts')
            ->assertRedirect(route('tenant.login'));

        $this->post('http://acme.platform.test/login', [
            'email' => 'bea@acme.test',
            'password' => 'password',
        ])->assertRedirect('http://acme.platform.test/app');

        $this->flushSession();
        $this->app['auth']->forgetGuards();

        $this->get('http://acme.platform.test/app/contacts')
            ->assertRedirect(route('tenant.login'));

        $this->post('http://acme.platform.test/login', [
            'email' => 'ada@acme.test',
            'password' => 'password',
        ])->assertRedirect('http://acme.platform.test/admin');
    }

    public function test_an_intended_url_in_the_same_area_is_kept(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'email' => 'ada@acme.test',
        ]);
        $tenant->run(function () {
            User::factory()->user()->create([
                'email' => 'bea@acme.test',
                'password' => 'password',
            ]);
        });

        $this->get('http://acme.platform.test/app/contacts/create')
            ->assertRedirect(route('tenant.login'));

        $this->post('http://acme.platform.test/login', [
            'email' => 'bea@acme.test',
            'password' => 'password',
        ])->assertRedirect('http://acme.platform.test/app/contacts/create');
    }

    public function test_every_route_in_the_other_area_is_forbidden(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'email' => 'ada@acme.test',
        ]);
        $tenant->run(function () {
            User::factory()->user()->create([
                'email' => 'bea@acme.test',
                'password' => 'password',
            ]);
        });

        $user = $this->post('http://acme.platform.test/login', [
            'email' => 'bea@acme.test',
            'password' => 'password',
        ]);
        $this->replaySession($user);

        $adminRoutes = $this->areaRoutes('tenant.admin.');
        $this->assertGreaterThan(0, count($adminRoutes));

        $failures = [];

        foreach ($adminRoutes as [$method, $url]) {
            $status = $this->request($method, $url)->baseResponse->getStatusCode();

            if ($status !== 403) {
                $failures[] = $method.' '.$url.' returned '.$status;
            }
        }

        $this->assertSame([], $failures);

        // The user session cookie is still on the test client. Sign out and
        // drop it, or the admin login is refused by the guest middleware.
        $this->post('http://acme.platform.test/logout');
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];

        $admin = $this->post('http://acme.platform.test/login', [
            'email' => 'ada@acme.test',
            'password' => 'password',
        ]);
        $this->replaySession($admin);

        $appRoutes = $this->areaRoutes('tenant.app.');
        $this->assertGreaterThan(0, count($appRoutes));

        $failures = [];

        foreach ($appRoutes as [$method, $url]) {
            $status = $this->request($method, $url)->baseResponse->getStatusCode();

            if ($status !== 403) {
                $failures[] = $method.' '.$url.' returned '.$status;
            }
        }

        $this->assertSame([], $failures);
    }

    public function test_a_user_still_cannot_open_a_private_contact_and_an_admin_can(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'email' => 'ada@acme.test',
        ]);

        $privateId = $tenant->run(function () {
            $owner = User::factory()->user()->create([
                'email' => 'bea@acme.test',
                'password' => 'password',
            ]);
            User::factory()->user()->create([
                'email' => 'cam@acme.test',
                'password' => 'password',
            ]);

            return app(CreateContact::class)($owner, 'Secret', null, null, null, false)->id;
        });

        $this->post('http://acme.platform.test/login', [
            'email' => 'cam@acme.test',
            'password' => 'password',
        ]);

        $this->get('http://acme.platform.test/app/contacts/'.$privateId)
            ->assertForbidden()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tenant/Forbidden')
                ->where('dashboardUrl', 'http://acme.platform.test/app'));

        $this->assertNotNull($tenant->run(fn () => Contact::query()->find($privateId)));

        $this->flushSession();
        $this->app['auth']->forgetGuards();

        $this->post('http://acme.platform.test/login', [
            'email' => 'ada@acme.test',
            'password' => 'password',
        ]);

        $this->get('http://acme.platform.test/admin/contacts/'.$privateId)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tenant/Contacts/Show')
                ->where('contact.name', 'Secret')
                ->where('area', 'admin'));
    }

    public function test_dashboards_count_visible_contacts_and_imports(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'email' => 'ada@acme.test',
        ]);

        $tenant->run(function () {
            $bea = User::factory()->user()->create([
                'email' => 'bea@acme.test',
                'password' => 'password',
            ]);
            $cam = User::factory()->user()->create([
                'email' => 'cam@acme.test',
                'password' => 'password',
            ]);

            app(CreateContact::class)($bea, 'Bea private', null, null, null, false);
            app(CreateContact::class)($bea, 'Bea shared', null, null, null, true);
            app(CreateContact::class)($cam, 'Cam private', null, null, null, false);

            ContactImport::factory()->create([
                'user_id' => $bea->id,
                'original_filename' => 'bea.csv',
                'status' => ImportStatus::Completed,
                'created_at' => now()->subDay(),
            ]);
            ContactImport::factory()->create([
                'user_id' => $cam->id,
                'original_filename' => 'old.csv',
                'status' => ImportStatus::Failed,
                'created_at' => now()->subDays(30),
            ]);
        });

        $this->post('http://acme.platform.test/login', [
            'email' => 'cam@acme.test',
            'password' => 'password',
        ]);

        $this->get('http://acme.platform.test/app')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tenant/App/Dashboard')
                ->where('myContactCount', 1)
                ->where('sharedWithMeCount', 1)
                ->has('recentImports', 1)
                ->where('recentImports.0.original_filename', 'old.csv'));

        $this->flushSession();
        $this->app['auth']->forgetGuards();

        $this->post('http://acme.platform.test/login', [
            'email' => 'ada@acme.test',
            'password' => 'password',
        ]);

        $this->get('http://acme.platform.test/admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tenant/Admin/Dashboard')
                ->where('contactCount', 3)
                ->where('sharedContactCount', 1)
                ->where('userCount', 3)
                ->where('adminCount', 1)
                ->where('recentImports', function ($rows) {
                    $counts = collect($rows)->pluck('count', 'status');

                    return (int) $counts['completed'] === 1 && (int) $counts['failed'] === 0;
                }));
    }

    public function test_workspace_settings_are_read_only_for_an_admin(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'name' => 'Ada',
            'email' => 'ada@acme.test',
        ]);
        $tenant->update(['name' => 'Acme Workspace']);
        $tenant->domains()->create([
            'domain' => 'acme.example.com',
            'is_primary' => false,
        ]);
        $tenant->run(function () {
            $owner = User::query()->where('email', 'ada@acme.test')->firstOrFail();
            $owner->is_owner = true;
            $owner->save();

            User::factory()->user()->create([
                'email' => 'bea@acme.test',
                'password' => 'password',
            ]);

            $admin = User::query()->where('email', 'ada@acme.test')->firstOrFail();
            $member = User::query()->where('email', 'bea@acme.test')->firstOrFail();

            $this->assertTrue(Gate::forUser($admin)->allows('view', TenantSettings::class));
            $this->assertFalse(Gate::forUser($member)->allows('view', TenantSettings::class));
        });

        $this->post('http://acme.platform.test/login', [
            'email' => 'bea@acme.test',
            'password' => 'password',
        ]);

        $this->get('http://acme.platform.test/admin/settings')->assertForbidden();

        $this->flushSession();
        $this->app['auth']->forgetGuards();

        $this->post('http://acme.platform.test/login', [
            'email' => 'ada@acme.test',
            'password' => 'password',
        ]);

        $this->get('http://acme.platform.test/admin/settings')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tenant/Admin/Settings')
                ->where('workspace.name', 'Acme Workspace')
                ->where('workspace.owner.email', 'ada@acme.test')
                ->where('workspace.domains', function ($domains) {
                    $rows = collect($domains)->keyBy('domain');

                    return ($rows['acme.platform.test']['is_primary'] ?? false) === true
                        && ($rows['acme.example.com']['is_primary'] ?? true) === false;
                }));
    }

    public function test_tenant_impersonation_lands_in_the_app_and_stop_returns_to_users(): void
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
        ]);

        $started = $this->replaySession($login)
            ->post('http://acme.platform.test/admin/users/'.$memberId.'/impersonate');
        $started->assertRedirect('http://acme.platform.test/app');

        $this->replaySession($started)
            ->get('http://acme.platform.test/app')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('area', 'app')
                ->where('auth.user.email', 'bea@acme.test'));

        $this->replaySession($started)
            ->get('http://acme.platform.test/admin')
            ->assertForbidden();

        $this->replaySession($started)
            ->post('http://acme.platform.test/impersonation/stop')
            ->assertRedirect('http://acme.platform.test/admin/users');
    }

    public function test_central_impersonation_lands_on_the_role_dashboard(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'email' => 'ada@acme.test',
        ]);
        $memberId = (int) $tenant->run(function () {
            return User::factory()->user()->create([
                'email' => 'bea@acme.test',
            ])->id;
        });
        $adminId = (int) $tenant->run(fn () => User::query()->where('email', 'ada@acme.test')->value('id'));
        $central = CentralAdmin::factory()->create([
            'role' => CentralRole::SuperAdmin,
        ]);

        $adminRedeem = $this->get($this->impersonationUrl($central, $tenant, $adminId));
        $adminRedeem->assertRedirect('http://acme.platform.test');

        $this->replaySession($adminRedeem)
            ->get('http://acme.platform.test/')
            ->assertRedirect('http://acme.platform.test/admin');

        $this->replaySession($adminRedeem)
            ->post('http://acme.platform.test/impersonation/stop');

        $this->flushSession();
        $this->app['auth']->forgetGuards();

        $userRedeem = $this->get($this->impersonationUrl($central, $tenant, $memberId));
        $userRedeem->assertRedirect('http://acme.platform.test');

        $this->replaySession($userRedeem)
            ->get('http://acme.platform.test/')
            ->assertRedirect('http://acme.platform.test/app');
    }

    private function request(string $method, string $url)
    {
        return match ($method) {
            'GET' => $this->get($url),
            'POST' => $this->post($url),
            'PUT' => $this->put($url),
            'PATCH' => $this->patch($url),
            'DELETE' => $this->delete($url),
            default => $this->call($method, $url),
        };
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    private function areaRoutes(string $prefix): array
    {
        $routes = [];

        foreach (Route::getRoutes() as $route) {
            $name = (string) $route->getName();

            if (! str_starts_with($name, $prefix)) {
                continue;
            }

            $uri = preg_replace('/\{[^}]+\}/', '1', $route->uri());

            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $routes[] = [$method, 'http://acme.platform.test/'.$uri];
            }
        }

        return $routes;
    }

    private function impersonationUrl(CentralAdmin $admin, Tenant $tenant, int $userId): string
    {
        $response = $this->actingAs($admin, 'central')->post(
            route('central.tenants.users.impersonate', ['tenant' => $tenant, 'user' => $userId]),
            [],
            ['X-Inertia' => 'true'],
        );

        $response->assertStatus(409);

        $this->app['auth']->forgetGuards();

        if ($this->app->resolved('session')) {
            $this->app->make('session')->forgetDrivers();
        }

        $this->app->forgetInstance('session.store');
        $this->app->forgetInstance('redirect');

        return (string) $response->headers->get('X-Inertia-Location');
    }
}
