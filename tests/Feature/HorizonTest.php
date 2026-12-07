<?php

namespace Tests\Feature;

use App\Enums\CentralRole;
use App\Enums\TenantRole;
use App\Jobs\ProvisionTenantJob;
use App\Models\CentralAdmin;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Laravel\Horizon\Tags;
use Tests\TestCase;

/**
 * No Redis: the dashboard page is rendered without reading queue data,
 * and the gate and tags are plain PHP.
 */
class HorizonTest extends TestCase
{
    use RefreshDatabase;

    public function test_view_horizon_allows_only_a_central_super_admin(): void
    {
        $superAdmin = CentralAdmin::factory()->make(['role' => CentralRole::SuperAdmin]);
        $support = CentralAdmin::factory()->make(['role' => CentralRole::Support]);
        $tenantUser = new User;
        $tenantUser->role = TenantRole::Admin;

        $this->assertTrue(Gate::forUser($superAdmin)->allows('viewHorizon'));
        $this->assertFalse(Gate::forUser($support)->allows('viewHorizon'));
        $this->assertFalse(Gate::forUser($tenantUser)->allows('viewHorizon'));
        $this->assertFalse(Gate::forUser(null)->allows('viewHorizon'));
    }

    public function test_the_horizon_domain_is_the_central_domain(): void
    {
        $this->assertNotNull(config('horizon.domain'));
        $this->assertSame(config('tenancy.central_domains')[0], config('horizon.domain'));
    }

    public function test_a_guest_is_sent_to_the_central_login(): void
    {
        $this->get('http://platform.test/horizon')
            ->assertRedirect(route('central.login'));
    }

    public function test_a_support_admin_is_refused(): void
    {
        $support = CentralAdmin::factory()->create(['role' => CentralRole::Support]);

        $this->actingAs($support, 'central')
            ->get('http://platform.test/horizon')
            ->assertForbidden();
    }

    public function test_a_super_admin_can_open_the_dashboard(): void
    {
        $admin = CentralAdmin::factory()->create(['role' => CentralRole::SuperAdmin]);

        $this->actingAs($admin, 'central')
            ->get('http://platform.test/horizon')
            ->assertOk();
    }

    public function test_a_tenant_domain_does_not_serve_horizon(): void
    {
        $admin = CentralAdmin::factory()->create(['role' => CentralRole::SuperAdmin]);

        $this->actingAs($admin, 'central')
            ->get('http://acme.platform.test/horizon')
            ->assertNotFound();
    }

    public function test_the_provisioning_job_is_tagged_with_its_tenant(): void
    {
        $job = new ProvisionTenantJob('acme');

        $this->assertSame(['provisioning', 'tenant:acme'], $job->tags());
        $this->assertSame(['provisioning', 'tenant:acme'], Tags::for($job));
    }
}
