<?php

namespace Tests\Tenancy;

use App\Enums\CentralRole;
use App\Models\CentralAdmin;
use App\Models\Tenant;
use App\Policies\TenantPolicy;
use Illuminate\Support\Facades\Gate;

class TenantPolicyTest extends TenantTestCase
{
    public function test_laravel_resolves_the_tenant_policy(): void
    {
        $this->assertInstanceOf(TenantPolicy::class, Gate::getPolicyFor(Tenant::class));
    }

    public function test_support_can_view_tenants_but_not_change_them(): void
    {
        $support = CentralAdmin::factory()->create([
            'role' => CentralRole::Support,
        ]);
        $tenant = new Tenant([
            'id' => 'acme',
            'name' => 'Acme',
        ]);

        $this->assertTrue(Gate::forUser($support)->allows('viewAny', Tenant::class));
        $this->assertTrue(Gate::forUser($support)->allows('view', $tenant));
        $this->assertTrue(Gate::forUser($support)->allows('impersonate', $tenant));

        $this->assertFalse(Gate::forUser($support)->allows('create', Tenant::class));

        foreach (['update', 'suspend', 'reactivate', 'delete', 'manageDomains'] as $ability) {
            $this->assertFalse(Gate::forUser($support)->allows($ability, $tenant));
        }
    }

    public function test_a_super_admin_can_manage_tenants(): void
    {
        $admin = CentralAdmin::factory()->create([
            'role' => CentralRole::SuperAdmin,
        ]);
        $tenant = new Tenant([
            'id' => 'acme',
            'name' => 'Acme',
        ]);

        $this->assertTrue(Gate::forUser($admin)->allows('viewAny', Tenant::class));
        $this->assertTrue(Gate::forUser($admin)->allows('view', $tenant));
        $this->assertTrue(Gate::forUser($admin)->allows('impersonate', $tenant));
        $this->assertTrue(Gate::forUser($admin)->allows('create', Tenant::class));

        foreach (['update', 'suspend', 'reactivate', 'delete', 'manageDomains'] as $ability) {
            $this->assertTrue(Gate::forUser($admin)->allows($ability, $tenant));
        }
    }
}
