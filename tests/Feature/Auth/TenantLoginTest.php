<?php

namespace Tests\Feature\Auth;

use App\Enums\TenantRole;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Tests\TestCase;

class TenantLoginTest extends TestCase
{
    use DatabaseMigrations;

    protected function tearDown(): void
    {
        if (isset($this->app)) {
            if (tenancy()->initialized) {
                tenancy()->end();
            }

            foreach (Tenant::all() as $tenant) {
                $name = $tenant->database()->getName();

                if (! str_starts_with($name, 'wl_test_')) {
                    throw new RuntimeException("Refusing to drop [{$name}].");
                }

                $tenant->delete();
            }

            // tenants:migrate leaves the migrator on the tenant connection.
            // Point it back at the central database before migrate:rollback.
            $this->app['migrator']->setConnection(config('database.default'));
        }

        parent::tearDown();
    }

    public function test_unknown_domains_are_not_found(): void
    {
        $this->get('http://unknown.platform.test/login')->assertNotFound();
    }

    public function test_tenant_user_can_log_in_and_out(): void
    {
        $tenant = Tenant::create(['id' => 'acme']);
        $tenant->domains()->create(['domain' => 'acme.platform.test']);
        $tenant->run(function () {
            User::factory()->create([
                'name' => 'Acme Admin',
                'email' => 'admin@example.com',
                'password' => 'password',
                'role' => TenantRole::Admin,
            ]);
        });

        $this->assertSame('wl_test_acme', $tenant->database()->getName());

        $this->get('http://acme.platform.test/login')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tenant/Login')
                ->where('context', 'tenant'));

        $this->post('http://acme.platform.test/login', [
            'email' => 'admin@example.com',
            'password' => 'password',
        ])->assertRedirect(route('tenant.dashboard'));

        $this->assertAuthenticatedAs(User::first(), 'tenant');

        $this->get('http://acme.platform.test/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tenant/Dashboard')
                ->where('auth.user.name', 'Acme Admin')
                ->where('auth.user.role', 'admin')
                ->where('context', 'tenant'));

        $this->post('http://acme.platform.test/logout')
            ->assertRedirect(route('tenant.login'));

        $this->assertGuest('tenant');
    }
}
