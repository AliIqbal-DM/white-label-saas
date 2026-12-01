<?php

namespace Tests\Tenancy;

use App\Actions\Tenants\AddDomain;
use App\Actions\Tenants\ReactivateTenant;
use App\Actions\Tenants\SuspendTenant;
use Inertia\Testing\AssertableInertia as Assert;
use Stancl\Tenancy\Resolvers\DomainTenantResolver;

class TenantSuspensionTest extends TenantTestCase
{
    public function test_a_suspended_tenant_is_blocked_on_every_domain_until_reactivated(): void
    {
        $this->assertFalse(DomainTenantResolver::$shouldCache);

        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'email' => 'ada@acme.test',
        ]);
        app(AddDomain::class)($tenant, 'acme.example.com', false);

        $this->post('http://acme.platform.test/login', [
            'email' => 'ada@acme.test',
            'password' => 'password',
        ])->assertRedirect(route('tenant.admin.dashboard'));

        app(SuspendTenant::class)($tenant);

        $tenant->refresh();
        $this->assertTrue($tenant->isSuspended());
        $this->assertNotNull($tenant->suspended_at);

        foreach ([
            'http://acme.platform.test/login',
            'http://acme.example.com/login',
            'http://acme.platform.test/admin',
            'http://acme.example.com/admin',
        ] as $url) {
            $this->get($url)
                ->assertForbidden()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('Tenant/Suspended')
                    ->where('branding.app_name', 'acme'));
        }

        app(ReactivateTenant::class)($tenant->fresh());

        $tenant->refresh();
        $this->assertTrue($tenant->isActive());
        $this->assertNull($tenant->suspended_at);

        $this->get('http://acme.example.com/admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Tenant/Admin/Dashboard'));

        $this->get('http://acme.platform.test/login')
            ->assertRedirect(route('tenant.admin.dashboard'));
    }
}
