<?php

namespace Tests\Tenancy;

use App\Enums\CentralRole;
use App\Enums\TenantRole;
use App\Models\CentralAdmin;
use App\Models\User;
use App\Policies\UserPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

class UserPolicyTest extends TenantTestCase
{
    public function test_laravel_resolves_the_user_policy(): void
    {
        $this->assertInstanceOf(UserPolicy::class, Gate::getPolicyFor(User::class));
    }

    public function test_only_a_tenant_admin_can_manage_users(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        $tenant->run(function () {
            $admin = User::query()->first();
            $other = User::factory()->user()->create();
            $member = User::factory()->user()->create();

            $adminGate = Gate::forUser($admin);
            $memberGate = Gate::forUser($member);

            $this->assertTrue($adminGate->allows('viewAny', User::class));
            $this->assertTrue($adminGate->allows('view', $other));
            $this->assertTrue($adminGate->allows('create', User::class));
            $this->assertTrue($adminGate->allows('update', $other));
            $this->assertTrue($adminGate->allows('update', $admin));
            $this->assertTrue($adminGate->allows('delete', $other));
            $this->assertFalse($adminGate->allows('delete', $admin));
            $this->assertTrue($adminGate->allows('resetPassword', $other));
            $this->assertFalse($adminGate->allows('resetPassword', $admin));

            $this->assertFalse($memberGate->allows('viewAny', User::class));
            $this->assertFalse($memberGate->allows('view', $other));
            $this->assertFalse($memberGate->allows('view', $member));
            $this->assertFalse($memberGate->allows('create', User::class));
            $this->assertFalse($memberGate->allows('update', $member));
            $this->assertFalse($memberGate->allows('update', $other));
            $this->assertFalse($memberGate->allows('delete', $other));
            $this->assertFalse($memberGate->allows('delete', $member));
            $this->assertFalse($memberGate->allows('resetPassword', $member));
            $this->assertFalse($memberGate->allows('resetPassword', $other));
        });
    }

    public function test_an_admin_outranks_a_user_and_not_another_admin(): void
    {
        $this->assertSame(1, TenantRole::User->rank());
        $this->assertSame(2, TenantRole::Admin->rank());
        $this->assertTrue(TenantRole::Admin->outranks(TenantRole::User));
        $this->assertFalse(TenantRole::Admin->outranks(TenantRole::Admin));
        $this->assertFalse(TenantRole::User->outranks(TenantRole::User));
        $this->assertFalse(TenantRole::User->outranks(TenantRole::Admin));
    }

    public function test_only_an_admin_can_impersonate_a_user(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        $tenant->run(function () {
            $admin = User::query()->first();
            $otherAdmin = User::factory()->admin()->create();
            $member = User::factory()->user()->create();

            $adminGate = Gate::forUser($admin);
            $memberGate = Gate::forUser($member);

            $this->assertTrue($adminGate->allows('impersonate', $member));
            $this->assertFalse($adminGate->allows('impersonate', $otherAdmin));
            $this->assertFalse($adminGate->allows('impersonate', $admin));
            $this->assertFalse($memberGate->allows('impersonate', $member));
            $this->assertFalse($memberGate->allows('impersonate', $admin));
            $this->assertFalse($memberGate->allows('impersonate', $otherAdmin));
        });
    }

    public function test_gate_uses_the_tenant_guard_on_a_tenant_route(): void
    {
        $this->createTenant('acme', 'acme.platform.test', [
            'email' => 'ada@acme.test',
        ]);

        $login = $this->post('http://acme.platform.test/login', [
            'email' => 'ada@acme.test',
            'password' => 'password',
        ]);

        $this->registerGateProbe('tenant.admin.dashboard');

        $this->replaySession($login)
            ->get('http://acme.platform.test/_gate')
            ->assertOk()
            ->assertJson([
                'guard' => 'tenant',
                'email' => 'ada@acme.test',
                'viewAny' => true,
            ]);
    }

    public function test_a_central_route_keeps_the_central_guard(): void
    {
        CentralAdmin::factory()->create([
            'email' => 'admin@platform.test',
            'password' => 'password',
            'role' => CentralRole::SuperAdmin,
        ]);

        $login = $this->post('http://platform.test/login', [
            'email' => 'admin@platform.test',
            'password' => 'password',
        ]);

        $this->registerGateProbe('central.dashboard');

        $this->replaySession($login)
            ->get('http://platform.test/_gate')
            ->assertOk()
            ->assertJson([
                'guard' => 'central',
                'email' => 'admin@platform.test',
            ]);
    }

    /**
     * The probe uses the same middleware as a real authenticated route,
     * so it fails if that route stops selecting its guard.
     */
    private function registerGateProbe(string $routeName): void
    {
        $middleware = Route::getRoutes()->getByName($routeName)->gatherMiddleware();

        Route::middleware($middleware)->get('/_gate', function () {
            $user = auth()->user();

            return response()->json([
                'guard' => auth()->getDefaultDriver(),
                'email' => $user?->email,
                // The central guard is a CentralAdmin. UserPolicy type-hints
                // the tenant user, so only ask it about a tenant user.
                'viewAny' => $user instanceof User
                    ? Gate::allows('viewAny', User::class)
                    : null,
            ]);
        });
    }
}
