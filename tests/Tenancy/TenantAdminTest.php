<?php

namespace Tests\Tenancy;

use App\Actions\Tenants\AddDomain;
use App\Enums\CentralRole;
use App\Enums\TenantStatus;
use App\Models\CentralAdmin;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;

class TenantAdminTest extends TenantTestCase
{
    public function test_guests_are_redirected_from_the_tenant_list(): void
    {
        $this->get(route('central.tenants.index'))
            ->assertRedirect(route('central.login'));
    }

    public function test_support_can_open_the_tenant_list_without_manage_abilities(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');
        $tenant->update(['name' => 'Acme Industries']);

        $this->actingAs($this->admin(CentralRole::Support), 'central')
            ->get(route('central.tenants.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Central/Tenants/Index')
                ->where('abilities.create', false)
                ->where('abilities.update', false)
                ->where('abilities.suspend', false)
                ->where('abilities.reactivate', false)
                ->where('abilities.delete', false)
                ->where('abilities.manageDomains', false)
                ->where('tenants.data.0.name', 'Acme Industries'));
    }

    public function test_a_super_admin_sees_tenants_on_the_list(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');
        $tenant->update(['name' => 'Acme Industries']);

        $this->actingAs($this->admin(CentralRole::SuperAdmin), 'central')
            ->get(route('central.tenants.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Central/Tenants/Index')
                ->where('abilities.create', true)
                ->where('filters.search', '')
                ->where('filters.status', 'all')
                ->where('tenants.per_page', 10)
                ->has('tenants.data', 1)
                ->where('tenants.data.0.id', 'acme')
                ->where('tenants.data.0.name', 'Acme Industries')
                ->where('tenants.data.0.status', 'active')
                ->where('tenants.data.0.users_count', 1)
                ->where('tenants.data.0.created_at', $tenant->created_at->format('M j, Y'))
                ->where('tenants.data.0.domains.0.domain', 'acme.platform.test')
                ->where('tenants.data.0.domains.0.is_primary', true));
    }

    public function test_the_tenant_list_searches_by_name_id_or_domain(): void
    {
        $acme = $this->createTenant('acme', 'acme.platform.test');
        $acme->update(['name' => 'Acme Industries']);
        $this->createTenant('globex', 'billing.example.com');

        $admin = $this->admin(CentralRole::SuperAdmin);

        $this->assertListedNames($admin, ['search' => 'Industries'], ['Acme Industries']);
        $this->assertListedNames($admin, ['search' => 'globex'], ['globex']);
        $this->assertListedNames($admin, ['search' => 'billing.example.com'], ['globex']);
        $this->assertListedNames($admin, ['search' => 'acme.platform.test'], ['Acme Industries']);
    }

    public function test_the_tenant_list_filters_by_status(): void
    {
        $acme = $this->createTenant('acme', 'acme.platform.test');
        $acme->update([
            'name' => 'Acme Industries',
            'status' => TenantStatus::Suspended,
        ]);
        $this->createTenant('globex', 'globex.platform.test');

        $admin = $this->admin(CentralRole::SuperAdmin);

        $this->actingAs($admin, 'central')
            ->get(route('central.tenants.index', ['status' => 'suspended']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.status', 'suspended')
                ->has('tenants.data', 1)
                ->where('tenants.data.0.name', 'Acme Industries')
                ->where('tenants.data.0.status', 'suspended'));

        $this->actingAs($admin, 'central')
            ->get(route('central.tenants.index', ['status' => 'active']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.status', 'active')
                ->has('tenants.data', 1)
                ->where('tenants.data.0.id', 'globex')
                ->where('tenants.data.0.status', 'active'));

        $this->actingAs($admin, 'central')
            ->get(route('central.tenants.index', ['status' => 'all']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.status', 'all')
                ->has('tenants.data', 2));
    }

    public function test_the_tenant_list_counts_users_in_that_tenants_database(): void
    {
        $acme = $this->createTenant('acme', 'acme.platform.test');
        $acme->update(['name' => 'Acme Industries']);
        $acme->run(fn () => User::factory()->count(2)->create());

        $this->createTenant('globex', 'globex.platform.test');

        $this->actingAs($this->admin(CentralRole::SuperAdmin), 'central')
            ->get(route('central.tenants.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('tenants.data.0.users_count', 3)
                ->where('tenants.data.1.users_count', 1));
    }

    public function test_the_tenant_list_paginates_ten_per_page_and_keeps_the_query_string(): void
    {
        foreach (range(1, 11) as $number) {
            $id = sprintf('page%02d', $number);
            $this->createTenant($id, $id.'.platform.test');
        }

        $this->actingAs($this->admin(CentralRole::SuperAdmin), 'central')
            ->get(route('central.tenants.index', [
                'search' => 'page',
                'status' => 'active',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('tenants.data', 10)
                ->where('tenants.per_page', 10)
                ->where('tenants.total', 11)
                ->where('filters.search', 'page')
                ->where('filters.status', 'active')
                ->where('tenants.next_page_url', function (string $url) {
                    return str_contains($url, 'search=page')
                        && str_contains($url, 'status=active')
                        && str_contains($url, 'page=2');
                }));
    }

    public function test_guests_are_redirected_from_a_tenant(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        $this->get(route('central.tenants.show', $tenant))
            ->assertRedirect(route('central.login'));
    }

    public function test_support_can_view_a_tenant_but_not_manage_it(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');
        $tenant->update(['name' => 'Acme Industries']);

        $this->actingAs($this->admin(CentralRole::Support), 'central')
            ->get(route('central.tenants.show', $tenant))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Central/Tenants/Show')
                ->where('tenant.id', 'acme')
                ->where('tenant.name', 'Acme Industries')
                ->where('tenant.status', 'active')
                ->where('tenant.created_at', $tenant->created_at->format('M j, Y'))
                ->where('tenant.domains.0.domain', 'acme.platform.test')
                ->where('tenant.domains.0.is_primary', true)
                ->where('abilities.update', false)
                ->where('abilities.suspend', false)
                ->where('abilities.reactivate', false)
                ->where('abilities.delete', false)
                ->where('abilities.manageDomains', false));
    }

    public function test_a_super_admin_can_view_a_tenant_and_its_domains(): void
    {
        config(['tenancy.dns_target' => 'tenants.example.net']);

        $tenant = $this->createTenant('acme', 'acme.platform.test');
        $tenant->update(['name' => 'Acme Industries']);
        app(AddDomain::class)($tenant, 'acme.example.com', false);

        $this->actingAs($this->admin(CentralRole::SuperAdmin), 'central')
            ->get(route('central.tenants.show', $tenant))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Central/Tenants/Show')
                ->where('abilities.update', true)
                ->where('abilities.suspend', true)
                ->where('abilities.reactivate', false)
                ->where('abilities.retryProvisioning', false)
                ->where('abilities.delete', true)
                ->where('abilities.manageDomains', true)
                ->where('tenant.domains.0.domain', 'acme.platform.test')
                ->where('tenant.domains.0.is_primary', true)
                ->where('tenant.domains.1.domain', 'acme.example.com')
                ->where('tenant.domains.1.is_primary', false)
                ->where('tenant.domains.1.is_subdomain', false)
                ->where('tenant.domains.0.is_subdomain', true)
                ->where('dnsTarget', 'tenants.example.net'));
    }

    public function test_guests_are_redirected_from_renaming_a_tenant(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        $this->get(route('central.tenants.edit', $tenant))
            ->assertRedirect(route('central.login'));

        $this->put(route('central.tenants.update', $tenant), [
            'name' => 'Renamed',
        ])->assertRedirect(route('central.login'));
    }

    public function test_support_cannot_rename_a_tenant(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');
        $tenant->update(['name' => 'Acme Industries']);

        $support = $this->admin(CentralRole::Support);

        $this->actingAs($support, 'central')
            ->get(route('central.tenants.edit', $tenant))
            ->assertForbidden();

        $this->actingAs($support, 'central')
            ->put(route('central.tenants.update', $tenant), [
                'name' => 'Renamed',
            ])
            ->assertForbidden();

        $this->assertSame('Acme Industries', $tenant->fresh()->name);
    }

    public function test_a_super_admin_can_rename_a_tenant_without_changing_its_id(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');
        $tenant->update(['name' => 'Acme Industries']);
        $database = $tenant->database()->getName();

        $admin = $this->admin(CentralRole::SuperAdmin);

        $this->actingAs($admin, 'central')
            ->get(route('central.tenants.edit', $tenant))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Central/Tenants/Edit')
                ->where('tenant.id', 'acme')
                ->where('tenant.name', 'Acme Industries')
                ->where('abilities.update', true));

        $this->actingAs($admin, 'central')
            ->put(route('central.tenants.update', $tenant), [
                'name' => '  Renamed Acme  ',
                'id' => 'renamed',
            ])
            ->assertRedirect(route('central.tenants.show', $tenant))
            ->assertSessionHas('success', 'Tenant updated.');

        $tenant->refresh();

        $this->assertSame('acme', $tenant->id);
        $this->assertSame('Renamed Acme', $tenant->name);
        $this->assertSame($database, $tenant->database()->getName());
    }

    public function test_renaming_a_tenant_requires_a_name(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');
        $tenant->update(['name' => 'Acme Industries']);

        $this->actingAs($this->admin(CentralRole::SuperAdmin), 'central')
            ->from(route('central.tenants.edit', $tenant))
            ->put(route('central.tenants.update', $tenant), [
                'name' => '   ',
            ])
            ->assertRedirect(route('central.tenants.edit', $tenant))
            ->assertSessionHasErrors('name');

        $this->assertSame('Acme Industries', $tenant->fresh()->name);
    }

    public function test_guests_are_redirected_from_suspending_a_tenant(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        $this->post(route('central.tenants.suspend', $tenant))
            ->assertRedirect(route('central.login'));

        $this->post(route('central.tenants.reactivate', $tenant))
            ->assertRedirect(route('central.login'));
    }

    public function test_support_cannot_suspend_or_reactivate_a_tenant(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');
        $support = $this->admin(CentralRole::Support);

        $this->actingAs($support, 'central')
            ->post(route('central.tenants.suspend', $tenant))
            ->assertForbidden();

        $this->actingAs($support, 'central')
            ->post(route('central.tenants.reactivate', $tenant))
            ->assertForbidden();

        $this->assertTrue($tenant->fresh()->isActive());
    }

    public function test_a_super_admin_can_suspend_and_reactivate_a_tenant(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');
        $admin = $this->admin(CentralRole::SuperAdmin);

        $this->actingAs($admin, 'central')
            ->post(route('central.tenants.suspend', $tenant))
            ->assertRedirect(route('central.tenants.show', $tenant))
            ->assertSessionHas('success', 'Tenant suspended.');

        $tenant->refresh();
        $this->assertTrue($tenant->isSuspended());
        $this->assertNotNull($tenant->suspended_at);

        $this->actingAs($admin, 'central')
            ->post(route('central.tenants.reactivate', $tenant))
            ->assertRedirect(route('central.tenants.show', $tenant))
            ->assertSessionHas('success', 'Tenant reactivated.');

        $tenant->refresh();
        $this->assertTrue($tenant->isActive());
        $this->assertNull($tenant->suspended_at);
    }

    public function test_guests_are_redirected_from_deleting_a_tenant(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        $this->delete(route('central.tenants.destroy', $tenant), [
            'name' => 'acme',
        ])->assertRedirect(route('central.login'));

        $this->assertNotNull(Tenant::query()->find('acme'));
    }

    public function test_support_cannot_delete_a_tenant(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');
        $tenant->update(['name' => 'Acme Industries']);

        $this->actingAs($this->admin(CentralRole::Support), 'central')
            ->delete(route('central.tenants.destroy', $tenant), [
                'name' => 'Acme Industries',
            ])
            ->assertForbidden();

        $this->assertNotNull(Tenant::query()->find('acme'));
    }

    public function test_deleting_a_tenant_requires_the_exact_name(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');
        $tenant->update(['name' => 'Acme Industries']);
        $database = $tenant->database()->getName();

        $admin = $this->admin(CentralRole::SuperAdmin);

        $this->actingAs($admin, 'central')
            ->followingRedirects()
            ->from(route('central.tenants.show', $tenant))
            ->delete(route('central.tenants.destroy', $tenant), [
                'name' => 'acme',
            ])
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Central/Tenants/Show')
                ->where('errors.name', 'Type the tenant name exactly to confirm deletion.')
                ->where('flash.error', 'Type the tenant name exactly to confirm deletion.'));

        $this->assertNotNull(Tenant::query()->find('acme'));
        $this->assertTrue($this->databaseExists($database));

        $this->actingAs($admin, 'central')
            ->delete(route('central.tenants.destroy', $tenant), [
                'name' => 'Acme Industries',
            ])
            ->assertRedirect(route('central.tenants.index'))
            ->assertSessionHas('success', 'Tenant deleted.');

        $this->assertNull(Tenant::query()->find('acme'));
        $this->assertFalse($this->databaseExists($database));
    }

    public function test_guests_are_redirected_from_domain_changes(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');
        $domain = $tenant->domains()->first();

        $this->post(route('central.tenants.domains.store', $tenant), [
            'domain' => 'acme.example.com',
        ])->assertRedirect(route('central.login'));

        $this->delete(route('central.tenants.domains.destroy', [$tenant, $domain]))
            ->assertRedirect(route('central.login'));

        $this->post(route('central.tenants.domains.primary', [$tenant, $domain]))
            ->assertRedirect(route('central.login'));
    }

    public function test_support_cannot_change_domains(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');
        $domain = $tenant->domains()->first();
        $support = $this->admin(CentralRole::Support);

        $this->actingAs($support, 'central')
            ->post(route('central.tenants.domains.store', $tenant), [
                'domain' => 'acme.example.com',
            ])
            ->assertForbidden();

        $this->actingAs($support, 'central')
            ->delete(route('central.tenants.domains.destroy', [$tenant, $domain]))
            ->assertForbidden();

        $this->actingAs($support, 'central')
            ->post(route('central.tenants.domains.primary', [$tenant, $domain]))
            ->assertForbidden();

        $this->assertSame(1, $tenant->domains()->count());
    }

    public function test_a_super_admin_can_add_a_domain(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        $this->actingAs($this->admin(CentralRole::SuperAdmin), 'central')
            ->post(route('central.tenants.domains.store', $tenant), [
                'domain' => ' Acme.Example.COM ',
                'is_primary' => false,
            ])
            ->assertRedirect(route('central.tenants.show', $tenant))
            ->assertSessionHas('success', 'Domain added.');

        $added = $tenant->domains()->where('domain', 'acme.example.com')->first();

        $this->assertNotNull($added);
        $this->assertFalse($added->is_primary);
    }

    public function test_a_super_admin_can_change_the_primary_domain(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');
        app(AddDomain::class)($tenant, 'acme.example.com', false);
        $secondary = $tenant->domains()->where('domain', 'acme.example.com')->first();

        $this->actingAs($this->admin(CentralRole::SuperAdmin), 'central')
            ->post(route('central.tenants.domains.primary', [$tenant, $secondary]))
            ->assertRedirect(route('central.tenants.show', $tenant))
            ->assertSessionHas('success', 'Primary domain updated.');

        $this->assertTrue($secondary->fresh()->is_primary);
        $this->assertFalse(
            $tenant->domains()->where('domain', 'acme.platform.test')->first()->is_primary,
        );
    }

    public function test_the_last_domain_cannot_be_removed(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');
        $domain = $tenant->domains()->first();

        $this->actingAs($this->admin(CentralRole::SuperAdmin), 'central')
            ->followingRedirects()
            ->from(route('central.tenants.show', $tenant))
            ->delete(route('central.tenants.domains.destroy', [$tenant, $domain]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Central/Tenants/Show')
                ->where('errors.domain', 'The last domain cannot be removed.')
                ->where('flash.error', 'The last domain cannot be removed.'));

        $this->assertSame(1, $tenant->domains()->count());
    }

    public function test_the_primary_domain_cannot_be_removed(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');
        app(AddDomain::class)($tenant, 'acme.example.com', false);
        $primary = $tenant->domains()->where('domain', 'acme.platform.test')->first();

        $this->actingAs($this->admin(CentralRole::SuperAdmin), 'central')
            ->followingRedirects()
            ->from(route('central.tenants.show', $tenant))
            ->delete(route('central.tenants.domains.destroy', [$tenant, $primary]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('errors.domain', 'Make another domain primary before removing this one.')
                ->where('flash.error', 'Make another domain primary before removing this one.'));

        $this->assertNotNull($primary->fresh());
    }

    public function test_a_duplicate_domain_is_rejected(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');
        $this->createTenant('globex', 'globex.platform.test');

        $this->actingAs($this->admin(CentralRole::SuperAdmin), 'central')
            ->followingRedirects()
            ->from(route('central.tenants.show', $tenant))
            ->post(route('central.tenants.domains.store', $tenant), [
                'domain' => 'globex.platform.test',
                'is_primary' => false,
            ])
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('errors.domain', 'The domain has already been taken.')
                ->where('flash.error', 'The domain has already been taken.'));
    }

    public function test_a_super_admin_can_remove_a_domain_that_is_not_primary(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');
        app(AddDomain::class)($tenant, 'acme.example.com', false);
        $secondary = $tenant->domains()->where('domain', 'acme.example.com')->first();

        $this->actingAs($this->admin(CentralRole::SuperAdmin), 'central')
            ->delete(route('central.tenants.domains.destroy', [$tenant, $secondary]))
            ->assertRedirect(route('central.tenants.show', $tenant))
            ->assertSessionHas('success', 'Domain removed.');

        $this->assertNull($secondary->fresh());
    }

    public function test_a_domain_from_another_tenant_cannot_be_changed(): void
    {
        $acme = $this->createTenant('acme', 'acme.platform.test');
        $globex = $this->createTenant('globex', 'globex.platform.test');
        $domain = $globex->domains()->first();

        $admin = $this->admin(CentralRole::SuperAdmin);

        $this->actingAs($admin, 'central')
            ->delete(route('central.tenants.domains.destroy', [$acme, $domain]))
            ->assertNotFound();

        $this->actingAs($admin, 'central')
            ->post(route('central.tenants.domains.primary', [$acme, $domain]))
            ->assertNotFound();

        $this->assertNotNull($domain->fresh());
    }

    private function databaseExists(string $database): bool
    {
        if (! str_starts_with($database, 'wl_test_')) {
            throw new RuntimeException("Refusing to inspect database [{$database}].");
        }

        return DB::selectOne(
            'select SCHEMA_NAME from information_schema.SCHEMATA where SCHEMA_NAME = ?',
            [$database],
        ) !== null;
    }

    private function admin(CentralRole $role): CentralAdmin
    {
        return CentralAdmin::factory()->create([
            'role' => $role,
        ]);
    }

    /**
     * @param  array<string, string>  $query
     * @param  list<string>  $names
     */
    private function assertListedNames(CentralAdmin $admin, array $query, array $names): void
    {
        $this->actingAs($admin, 'central')
            ->get(route('central.tenants.index', $query))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Central/Tenants/Index')
                ->has('tenants.data', count($names))
                ->where('tenants.data', function ($rows) use ($names) {
                    $actual = collect($rows)->pluck('name')->sort()->values()->all();

                    return $actual === collect($names)->sort()->values()->all();
                }));
    }
}
