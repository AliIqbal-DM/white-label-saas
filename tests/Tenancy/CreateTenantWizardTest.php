<?php

namespace Tests\Tenancy;

use App\Enums\CentralRole;
use App\Models\CentralAdmin;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;

class CreateTenantWizardTest extends TenantTestCase
{
    protected function tearDown(): void
    {
        if (isset($this->app)) {
            $this->deleteCreatedTenants();

            foreach (['wl_test_acme', 'wl_test_acme_corp'] as $database) {
                $this->dropTestDatabase($database);
            }
        }

        parent::tearDown();
    }

    public function test_guests_are_redirected_from_the_creation_wizard(): void
    {
        $this->get(route('central.tenants.create'))
            ->assertRedirect(route('central.login'));

        $this->post(route('central.tenants.create.validate'), [
            'step' => 'details',
            'name' => 'Acme',
        ])->assertRedirect(route('central.login'));
    }

    public function test_support_cannot_open_or_validate_the_wizard(): void
    {
        $support = $this->admin(CentralRole::Support);

        $this->actingAs($support, 'central')
            ->get(route('central.tenants.create'))
            ->assertForbidden();

        $this->actingAs($support, 'central')
            ->postJson(route('central.tenants.create.validate'), [
                'step' => 'details',
                'name' => 'Acme',
            ])
            ->assertForbidden();
    }

    public function test_a_super_admin_sees_the_wizard_steps(): void
    {
        $this->actingAs($this->admin(CentralRole::SuperAdmin), 'central')
            ->get(route('central.tenants.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Central/Tenants/Create')
                ->where('centralDomain', 'platform.test')
                ->where('steps.0.key', 'details')
                ->where('steps.1.key', 'domains')
                ->where('steps.2.key', 'admin')
                ->where('steps.3.key', 'review'));
    }

    public function test_details_are_accepted_when_the_name_can_become_a_tenant_id(): void
    {
        $this->actingAs($this->admin(CentralRole::SuperAdmin), 'central')
            ->postJson(route('central.tenants.create.validate'), [
                'step' => 'details',
                'name' => '  Acme Corp  ',
            ])
            ->assertNoContent();
    }

    public function test_details_reject_a_blank_name(): void
    {
        $this->actingAs($this->admin(CentralRole::SuperAdmin), 'central')
            ->postJson(route('central.tenants.create.validate'), [
                'step' => 'details',
                'name' => '   ',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => 'The name field is required.']);
    }

    public function test_details_reject_a_name_that_is_too_long(): void
    {
        $this->actingAs($this->admin(CentralRole::SuperAdmin), 'central')
            ->postJson(route('central.tenants.create.validate'), [
                'step' => 'details',
                'name' => str_repeat('a', 256),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => 'The name field must not be greater than 255 characters.']);
    }

    public function test_details_reject_a_name_that_cannot_become_a_tenant_id(): void
    {
        $admin = $this->admin(CentralRole::SuperAdmin);

        $this->actingAs($admin, 'central')
            ->postJson(route('central.tenants.create.validate'), [
                'step' => 'details',
                'name' => '!!!',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => 'The name must produce a tenant id of 1 to 50 characters.']);

        $this->actingAs($admin, 'central')
            ->postJson(route('central.tenants.create.validate'), [
                'step' => 'details',
                'name' => str_repeat('a', 51),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => 'The name must produce a tenant id of 1 to 50 characters.']);
    }

    public function test_details_reject_a_name_that_matches_an_existing_tenant(): void
    {
        $this->createTenant('acme', 'acme.platform.test');

        $this->actingAs($this->admin(CentralRole::SuperAdmin), 'central')
            ->postJson(route('central.tenants.create.validate'), [
                'step' => 'details',
                'name' => 'Acme',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => 'A tenant with this name already exists.']);
    }

    public function test_domains_are_accepted_for_a_subdomain_and_a_custom_domain(): void
    {
        $this->actingAs($this->admin(CentralRole::SuperAdmin), 'central')
            ->postJson(route('central.tenants.create.validate'), [
                'step' => 'domains',
                'domains' => [
                    ['type' => 'subdomain', 'label' => 'Acme', 'is_primary' => true],
                    ['type' => 'custom', 'domain' => ' Acme.Example.COM ', 'is_primary' => false],
                ],
            ])
            ->assertNoContent();
    }

    public function test_domains_reject_an_empty_list(): void
    {
        $this->actingAs($this->admin(CentralRole::SuperAdmin), 'central')
            ->postJson(route('central.tenants.create.validate'), [
                'step' => 'domains',
                'domains' => [],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('domains');
    }

    public function test_domains_reject_a_blank_subdomain_label(): void
    {
        $this->actingAs($this->admin(CentralRole::SuperAdmin), 'central')
            ->postJson(route('central.tenants.create.validate'), [
                'step' => 'domains',
                'domains' => [
                    ['type' => 'subdomain', 'label' => ' ', 'is_primary' => true],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['domains.0.label' => 'The label must be a single hostname label.']);
    }

    public function test_domains_reject_a_label_that_is_not_a_single_hostname_label(): void
    {
        $this->actingAs($this->admin(CentralRole::SuperAdmin), 'central')
            ->postJson(route('central.tenants.create.validate'), [
                'step' => 'domains',
                'domains' => [
                    ['type' => 'subdomain', 'label' => 'acme.extra', 'is_primary' => true],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['domains.0.label' => 'The label must be a single hostname label.']);
    }

    public function test_domains_reject_a_reserved_subdomain(): void
    {
        $this->actingAs($this->admin(CentralRole::SuperAdmin), 'central')
            ->postJson(route('central.tenants.create.validate'), [
                'step' => 'domains',
                'domains' => [
                    ['type' => 'subdomain', 'label' => 'www', 'is_primary' => true],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['domains.0.domain' => 'The domain is reserved.']);
    }

    public function test_domains_reject_a_custom_hostname_with_a_protocol(): void
    {
        $this->actingAs($this->admin(CentralRole::SuperAdmin), 'central')
            ->postJson(route('central.tenants.create.validate'), [
                'step' => 'domains',
                'domains' => [
                    ['type' => 'custom', 'domain' => 'https://acme.com', 'is_primary' => true],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['domains.0.domain' => 'The domain must be a hostname, without a protocol, path, or port.']);
    }

    public function test_domains_reject_a_domain_another_tenant_already_uses(): void
    {
        $this->createTenant('acme', 'acme.platform.test');

        $this->actingAs($this->admin(CentralRole::SuperAdmin), 'central')
            ->postJson(route('central.tenants.create.validate'), [
                'step' => 'domains',
                'domains' => [
                    ['type' => 'subdomain', 'label' => 'acme', 'is_primary' => true],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['domains.0.domain' => 'The domain has already been taken.']);
    }

    public function test_domains_reject_the_same_hostname_twice(): void
    {
        $this->actingAs($this->admin(CentralRole::SuperAdmin), 'central')
            ->postJson(route('central.tenants.create.validate'), [
                'step' => 'domains',
                'domains' => [
                    ['type' => 'subdomain', 'label' => 'acme', 'is_primary' => true],
                    ['type' => 'custom', 'domain' => 'acme.platform.test', 'is_primary' => false],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['domains' => 'Each domain can only be added once.']);
    }

    public function test_domains_require_exactly_one_primary(): void
    {
        $admin = $this->admin(CentralRole::SuperAdmin);

        $this->actingAs($admin, 'central')
            ->postJson(route('central.tenants.create.validate'), [
                'step' => 'domains',
                'domains' => [
                    ['type' => 'subdomain', 'label' => 'acme', 'is_primary' => false],
                    ['type' => 'custom', 'domain' => 'acme.example.com', 'is_primary' => false],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['domains' => 'A tenant needs exactly one primary domain.']);

        $this->actingAs($admin, 'central')
            ->postJson(route('central.tenants.create.validate'), [
                'step' => 'domains',
                'domains' => [
                    ['type' => 'subdomain', 'label' => 'acme', 'is_primary' => true],
                    ['type' => 'custom', 'domain' => 'acme.example.com', 'is_primary' => true],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['domains' => 'A tenant needs exactly one primary domain.']);
    }

    public function test_the_first_admin_is_accepted_when_the_password_is_confirmed(): void
    {
        $this->actingAs($this->admin(CentralRole::SuperAdmin), 'central')
            ->postJson(route('central.tenants.create.validate'), [
                'step' => 'admin',
                'admin' => [
                    'name' => 'Ada',
                    'email' => 'ada@acme.test',
                    'password' => 'wizard-secret-password',
                    'password_confirmation' => 'wizard-secret-password',
                ],
            ])
            ->assertNoContent();

        $this->assertStringNotContainsString('wizard-secret-password', json_encode(session()->all()));
    }

    public function test_the_first_admin_rejects_an_invalid_email(): void
    {
        $this->actingAs($this->admin(CentralRole::SuperAdmin), 'central')
            ->postJson(route('central.tenants.create.validate'), [
                'step' => 'admin',
                'admin' => [
                    'name' => 'Ada',
                    'email' => 'not-an-email',
                    'password' => 'password',
                    'password_confirmation' => 'password',
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['admin.email' => 'The email field must be a valid email address.']);
    }

    public function test_the_first_admin_requires_a_name(): void
    {
        $this->actingAs($this->admin(CentralRole::SuperAdmin), 'central')
            ->postJson(route('central.tenants.create.validate'), [
                'step' => 'admin',
                'admin' => [
                    'name' => ' ',
                    'email' => 'ada@acme.test',
                    'password' => 'password',
                    'password_confirmation' => 'password',
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['admin.name' => 'The name field is required.']);
    }

    public function test_the_first_admin_rejects_a_password_that_does_not_match(): void
    {
        $this->actingAs($this->admin(CentralRole::SuperAdmin), 'central')
            ->postJson(route('central.tenants.create.validate'), [
                'step' => 'admin',
                'admin' => [
                    'name' => 'Ada',
                    'email' => 'ada@acme.test',
                    'password' => 'wizard-secret-password',
                    'password_confirmation' => 'different',
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['admin.password' => 'The password field confirmation does not match.']);

        $this->assertStringNotContainsString('wizard-secret-password', json_encode(session()->all()));
    }

    public function test_an_unknown_step_is_rejected(): void
    {
        $this->actingAs($this->admin(CentralRole::SuperAdmin), 'central')
            ->postJson(route('central.tenants.create.validate'), [
                'step' => 'branding',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('step');
    }

    private function admin(CentralRole $role): CentralAdmin
    {
        return CentralAdmin::factory()->create([
            'role' => $role,
        ]);
    }

    private function dropTestDatabase(string $database): void
    {
        if (! str_starts_with($database, 'wl_test_')) {
            throw new RuntimeException("Refusing to drop [{$database}].");
        }

        DB::statement("DROP DATABASE IF EXISTS `{$database}`");
    }
}
