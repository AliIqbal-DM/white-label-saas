<?php

namespace Tests\Tenancy\Isolation;

use App\Models\CentralAdmin;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

class SessionIsolationTest extends IsolationTestCase
{
    public function test_a_tenant_cookie_is_a_guest_on_the_other_tenant(): void
    {
        $this->tenants();

        $acme = $this->login('acme.platform.test', 'ada@acme.test');
        $acme->assertRedirect(route('tenant.dashboard'));

        $this->replaySession($acme)
            ->get('http://acme.platform.test/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('auth.user.email', 'ada@acme.test'));

        $this->replaySession($acme)
            ->get('http://globex.platform.test/dashboard')
            ->assertRedirect(route('tenant.login'));

        $this->assertGuest('tenant');

        $globex = $this->login('globex.platform.test', 'gus@globex.test');
        $globex->assertRedirect(route('tenant.dashboard'));

        $this->replaySession($globex)
            ->get('http://globex.platform.test/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('auth.user.email', 'gus@globex.test'));

        $this->replaySession($globex)
            ->get('http://acme.platform.test/dashboard')
            ->assertRedirect(route('tenant.login'));

        $this->assertGuest('tenant');
    }

    public function test_a_central_session_and_a_tenant_session_do_not_cross_hosts(): void
    {
        $this->tenants();

        CentralAdmin::factory()->create([
            'email' => 'admin@platform.test',
            'password' => 'password',
        ]);

        $central = $this->login('platform.test', 'admin@platform.test');
        $central->assertRedirect(route('central.dashboard'));

        $this->replaySession($central)
            ->get('http://platform.test/dashboard')
            ->assertOk();

        $this->replaySession($central)
            ->get('http://acme.platform.test/dashboard')
            ->assertRedirect(route('tenant.login'));

        $this->assertGuest('tenant');

        $this->replaySession($central)
            ->get('http://globex.platform.test/dashboard')
            ->assertRedirect(route('tenant.login'));

        $tenant = $this->login('acme.platform.test', 'ada@acme.test');
        $tenant->assertRedirect(route('tenant.dashboard'));

        $this->replaySession($tenant)
            ->get('http://platform.test/dashboard')
            ->assertRedirect(route('central.login'));

        $this->assertGuest('central');

        $this->replaySession($central)
            ->get('http://platform.test/dashboard')
            ->assertOk();
    }

    public function test_an_impersonated_session_cookie_is_a_guest_on_another_tenant(): void
    {
        $this->tenants();

        $beaId = $this->userId($this->acme, 'bea@acme.test');
        $login = $this->login('acme.platform.test', 'ada@acme.test');

        $started = $this->replaySession($login)
            ->post('http://acme.platform.test/users/'.$beaId.'/impersonate');

        $started->assertRedirect('http://acme.platform.test/dashboard');

        $this->replaySession($started)
            ->get('http://acme.platform.test/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('auth.user.email', 'bea@acme.test'));

        $this->replaySession($started)
            ->get('http://globex.platform.test/dashboard')
            ->assertRedirect(route('tenant.login'));

        $this->assertGuest('tenant');

        $this->replaySession($started)
            ->get('http://acme.platform.test/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('auth.user.email', 'bea@acme.test'));
    }

    public function test_session_rows_exist_only_in_that_tenants_sessions_table(): void
    {
        $this->tenants();

        $acme = $this->login('acme.platform.test', 'ada@acme.test');
        $globex = $this->login('globex.platform.test', 'gus@globex.test');

        $acmeId = $acme->getCookie(config('session.cookie'))->getValue();
        $globexId = $globex->getCookie(config('session.cookie'))->getValue();
        $this->assertNotSame($acmeId, $globexId);

        $central = $this->centralConnection();

        $this->acme->run(function () use ($acmeId, $globexId) {
            $this->assertDatabaseHas('sessions', ['id' => $acmeId]);
            $this->assertDatabaseMissing('sessions', ['id' => $globexId]);
        });

        $this->globex->run(function () use ($acmeId, $globexId) {
            $this->assertDatabaseHas('sessions', ['id' => $globexId]);
            $this->assertDatabaseMissing('sessions', ['id' => $acmeId]);
        });

        $this->assertDatabaseMissing('sessions', ['id' => $acmeId], $central);
        $this->assertDatabaseMissing('sessions', ['id' => $globexId], $central);
    }

    public function test_logging_out_of_one_tenant_leaves_the_other_signed_in(): void
    {
        $this->tenants();

        $acme = $this->login('acme.platform.test', 'ada@acme.test');
        $globex = $this->login('globex.platform.test', 'gus@globex.test');

        $this->replaySession($acme)
            ->post('http://acme.platform.test/logout')
            ->assertRedirect(route('tenant.login'));

        $this->replaySession($acme)
            ->get('http://acme.platform.test/dashboard')
            ->assertRedirect(route('tenant.login'));

        $this->replaySession($globex)
            ->get('http://globex.platform.test/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('auth.user.email', 'gus@globex.test'));

        $this->replaySession($globex)
            ->post('http://globex.platform.test/logout')
            ->assertRedirect(route('tenant.login'));

        $this->replaySession($globex)
            ->get('http://globex.platform.test/dashboard')
            ->assertRedirect(route('tenant.login'));
    }

    public function test_failed_logins_in_one_tenant_do_not_throttle_the_other(): void
    {
        $this->tenants();

        $this->acme->run(function () {
            User::factory()->user()->create([
                'name' => 'Sam Acme',
                'email' => 'sam@shared.test',
                'password' => 'password',
            ]);
        });
        $this->globex->run(function () {
            User::factory()->user()->create([
                'name' => 'Sam Globex',
                'email' => 'sam@shared.test',
                'password' => 'password',
            ]);
        });

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $failed = $this->failLogin('acme.platform.test', 'sam@shared.test');
            $failed->assertSessionHasErrors('email');
            $this->assertStringNotContainsString('Too many', $this->emailError($failed));
        }

        $blocked = $this->failLogin('acme.platform.test', 'sam@shared.test');
        $blocked->assertSessionHasErrors('email');
        $this->assertStringContainsString('Too many', $this->emailError($blocked));

        $globex = $this->failLogin('globex.platform.test', 'sam@shared.test');
        $globex->assertSessionHasErrors('email');
        $this->assertStringNotContainsString('Too many', $this->emailError($globex));

        $this->login('globex.platform.test', 'sam@shared.test')
            ->assertRedirect(route('tenant.dashboard'));

        $stillBlocked = $this->failLogin('acme.platform.test', 'sam@shared.test');
        $stillBlocked->assertSessionHasErrors('email');
        $this->assertStringContainsString('Too many', $this->emailError($stillBlocked));
    }

    private function failLogin(string $domain, string $email): TestResponse
    {
        $this->leaveTenant();

        return $this->from('http://'.$domain.'/login')->post('http://'.$domain.'/login', [
            'email' => $email,
            'password' => 'wrong-password',
        ]);
    }

    private function emailError(TestResponse $response): string
    {
        $error = $response->baseResponse->getSession()?->get('errors');

        $this->assertNotNull($error);

        return (string) collect($error->get('email'))->first();
    }
}
