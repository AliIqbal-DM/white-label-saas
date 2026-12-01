<?php

namespace Tests\Tenancy;

use App\Models\CentralAdmin;

class SessionIsolationTest extends TenantTestCase
{
    public function test_a_session_cookie_from_one_tenant_is_a_guest_on_another(): void
    {
        $this->createTenant('acme', 'acme.platform.test', [
            'email' => 'ada@acme.test',
        ]);
        $this->createTenant('globex', 'globex.platform.test');

        $login = $this->post('http://acme.platform.test/login', [
            'email' => 'ada@acme.test',
            'password' => 'password',
        ]);

        $login->assertRedirect(route('tenant.admin.dashboard'));

        $this->replaySession($login)
            ->get('http://acme.platform.test/admin')
            ->assertOk();

        $this->replaySession($login)
            ->get('http://globex.platform.test/admin')
            ->assertRedirect(route('tenant.login'));

        $this->assertGuest('tenant');
    }

    public function test_a_central_session_cookie_is_a_guest_on_a_tenant_domain(): void
    {
        CentralAdmin::factory()->create([
            'email' => 'admin@platform.test',
            'password' => 'password',
        ]);
        $this->createTenant('acme', 'acme.platform.test');

        $login = $this->post('http://platform.test/login', [
            'email' => 'admin@platform.test',
            'password' => 'password',
        ]);

        $login->assertRedirect(route('central.dashboard'));

        $this->replaySession($login)
            ->get('http://acme.platform.test/admin')
            ->assertRedirect(route('tenant.login'));

        $this->assertGuest('tenant');
    }

    public function test_a_tenant_session_cookie_is_a_guest_on_the_central_domain(): void
    {
        $this->createTenant('acme', 'acme.platform.test', [
            'email' => 'ada@acme.test',
        ]);

        $login = $this->post('http://acme.platform.test/login', [
            'email' => 'ada@acme.test',
            'password' => 'password',
        ]);

        $login->assertRedirect(route('tenant.admin.dashboard'));

        $this->replaySession($login)
            ->get('http://platform.test/dashboard')
            ->assertRedirect(route('central.login'));

        $this->assertGuest('central');
    }

    public function test_tenant_login_stores_the_session_in_the_tenant_database(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'email' => 'ada@acme.test',
        ]);

        $login = $this->post('http://acme.platform.test/login', [
            'email' => 'ada@acme.test',
            'password' => 'password',
        ]);

        $login->assertRedirect(route('tenant.admin.dashboard'));

        $sessionId = $login->getCookie(config('session.cookie'))->getValue();
        $central = config('tenancy.database.central_connection');

        $tenant->run(function () use ($sessionId) {
            $this->assertDatabaseHas('sessions', ['id' => $sessionId]);
        });

        $this->assertDatabaseMissing('sessions', ['id' => $sessionId], $central);
        $this->assertDatabaseCount('sessions', 0, $central);
    }
}
