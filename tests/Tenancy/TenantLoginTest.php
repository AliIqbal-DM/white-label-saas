<?php

namespace Tests\Tenancy;

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

class TenantLoginTest extends TenantTestCase
{
    public function test_a_tenant_user_can_log_in_on_their_domain(): void
    {
        $this->createTenant('acme', 'acme.platform.test', [
            'name' => 'Acme Admin',
            'email' => 'ada@acme.test',
        ]);

        $this->get('http://acme.platform.test/login')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tenant/Login')
                ->where('context', 'tenant'));

        $this->post('http://acme.platform.test/login', [
            'email' => 'ada@acme.test',
            'password' => 'password',
        ])->assertRedirect(route('tenant.admin.dashboard'));

        $this->assertAuthenticatedAs(User::query()->first(), 'tenant');

        $this->get('http://acme.platform.test/admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tenant/Admin/Dashboard')
                ->where('auth.user.name', 'Acme Admin')
                ->where('auth.user.role', 'admin')
                ->where('context', 'tenant'));

        $this->post('http://acme.platform.test/logout')
            ->assertRedirect(route('tenant.login'));

        $this->assertGuest('tenant');
    }

    public function test_a_user_from_one_tenant_cannot_log_in_on_another(): void
    {
        $this->createTenant('acme', 'acme.platform.test', [
            'email' => 'admin@example.com',
            'password' => 'acme-password',
        ]);
        $this->createTenant('globex', 'globex.platform.test', [
            'email' => 'admin@example.com',
            'password' => 'globex-password',
        ]);

        $this->post('http://globex.platform.test/login', [
            'email' => 'admin@example.com',
            'password' => 'acme-password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest('tenant');

        $this->post('http://globex.platform.test/login', [
            'email' => 'admin@example.com',
            'password' => 'globex-password',
        ])->assertRedirect(route('tenant.admin.dashboard'));

        $this->assertAuthenticated('tenant');
    }

    public function test_unknown_domains_are_not_found(): void
    {
        $this->get('http://unknown.platform.test/login')->assertNotFound();
    }

    public function test_guests_on_a_tenant_domain_are_sent_to_tenant_login(): void
    {
        $this->createTenant('acme', 'acme.platform.test');

        $this->get('http://acme.platform.test/admin')
            ->assertRedirect(route('tenant.login'));
    }
}
