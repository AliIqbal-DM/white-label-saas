<?php

namespace Tests\Feature\Auth;

use App\Enums\CentralRole;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\CentralAdmin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CentralLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_sent_to_the_central_login(): void
    {
        $this->get(route('central.dashboard'))
            ->assertRedirect(route('central.login'));
    }

    public function test_central_admin_can_log_in_and_out(): void
    {
        $admin = CentralAdmin::factory()->create([
            'email' => 'admin@platform.test',
            'password' => 'password',
            'role' => CentralRole::SuperAdmin,
        ]);

        $this->get(route('central.login'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Central/Login'));

        $this->post(route('central.login'), [
            'email' => 'admin@platform.test',
            'password' => 'password',
        ])->assertRedirect(route('central.dashboard'));

        $this->assertAuthenticatedAs($admin, 'central');

        $this->get(route('central.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Central/Dashboard')
                ->where('auth.user.email', 'admin@platform.test')
                ->where('auth.user.role', 'super_admin')
                ->where('context', 'central'));

        $this->post(route('central.logout'))
            ->assertRedirect(route('central.login'));

        $this->assertGuest('central');
    }

    public function test_central_login_fails_with_the_wrong_password(): void
    {
        CentralAdmin::factory()->create([
            'email' => 'admin@platform.test',
            'password' => 'password',
        ]);

        $this->post(route('central.login'), [
            'email' => 'admin@platform.test',
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest('central');
    }

    public function test_login_throttle_key_includes_the_host(): void
    {
        $acme = LoginRequest::create('http://acme.platform.test/login', 'POST', [
            'email' => 'Admin@Example.com',
        ]);
        $globex = LoginRequest::create('http://globex.platform.test/login', 'POST', [
            'email' => 'Admin@Example.com',
        ]);

        $acme->setContainer($this->app);
        $globex->setContainer($this->app);

        $this->assertStringContainsString('admin@example.com', $acme->throttleKey());
        $this->assertStringContainsString('acme.platform.test', $acme->throttleKey());
        $this->assertStringContainsString('globex.platform.test', $globex->throttleKey());
        $this->assertNotSame($acme->throttleKey(), $globex->throttleKey());
    }
}
