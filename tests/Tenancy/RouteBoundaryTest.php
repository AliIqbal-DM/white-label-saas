<?php

namespace Tests\Tenancy;

use Inertia\Testing\AssertableInertia as Assert;

class RouteBoundaryTest extends TenantTestCase
{
    public function test_tenant_routes_are_not_served_on_the_central_domain(): void
    {
        $this->get('http://platform.test/login')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Central/Login'));
    }

    public function test_central_routes_are_not_served_on_a_tenant_domain(): void
    {
        $this->createTenant('acme', 'acme.platform.test');

        $this->get('http://acme.platform.test/login')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Tenant/Login'));
    }
}
