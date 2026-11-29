<?php

namespace Tests\Tenancy;

use App\Enums\CentralRole;
use App\Models\CentralAdmin;
use App\Models\Domain;
use App\Models\Tenant;
use App\Models\User;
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

        $this->post(route('central.tenants.store'), $this->payload())
            ->assertRedirect(route('central.login'));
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

        $this->actingAs($support, 'central')
            ->post(route('central.tenants.store'), $this->payload())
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
                ->where('steps.2.key', 'branding')
                ->where('steps.3.key', 'admin')
                ->where('steps.4.key', 'review'));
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

    public function test_a_super_admin_creates_a_tenant_and_its_admin_can_log_in(): void
    {
        $this->tenantIds[] = 'acme_corp';

        $this->actingAs($this->admin(CentralRole::SuperAdmin), 'central')
            ->post(route('central.tenants.store'), $this->payload())
            ->assertRedirect(route('central.tenants.show', 'acme_corp'))
            ->assertSessionHas('success', 'Tenant created.');

        $tenant = Tenant::query()->find('acme_corp');

        $this->assertNotNull($tenant);
        $this->assertSame('Acme Corp', $tenant->name);
        $this->assertSame('Acme Desk', $tenant->branding->app_name);
        $this->assertSame('#112233', $tenant->branding->primary_color);
        $this->assertSame('#ABCDEF', $tenant->branding->accent_color);
        $this->assertSame('help@acme.test', $tenant->branding->support_email);
        $this->assertSame('acme.platform.test', $tenant->primaryDomain->domain);
        $this->assertTrue($tenant->primaryDomain->is_primary);
        $this->assertFalse($tenant->domains->firstWhere('domain', 'acme.example.com')->is_primary);

        $this->post('http://acme.platform.test/login', [
            'email' => 'ada@acme.test',
            'password' => 'password',
        ])->assertRedirect(route('tenant.dashboard'));
    }

    public function test_a_failed_creation_leaves_nothing_behind(): void
    {
        User::creating(function () {
            throw new RuntimeException('forced failure after the database was created');
        });

        $this->tenantIds[] = 'acme';

        $response = $this->actingAs($this->admin(CentralRole::SuperAdmin), 'central')
            ->post(route('central.tenants.store'), $this->payload('Acme', 'acme', 'wizard-secret-password'));

        $response->assertRedirect(route('central.tenants.create'));
        $response->assertSessionHas('error', 'The tenant could not be created. Nothing was saved.');
        $response->assertSessionHas('wizard_step', 'review');

        $draft = session('draft');

        $this->assertSame('Acme', $draft['name']);
        $this->assertArrayNotHasKey('password', $draft['admin']);
        $this->assertStringNotContainsString('wizard-secret-password', (string) $response->headers->get('Location'));
        $this->assertStringNotContainsString('wizard-secret-password', json_encode(session()->all()));

        $this->assertNull(Tenant::query()->find('acme'));
        $this->assertSame(0, Domain::query()->count());
        $this->assertFalse($this->databaseExists('wl_test_acme'));
    }

    public function test_a_final_validation_error_returns_to_the_first_failing_step(): void
    {
        $response = $this->actingAs($this->admin(CentralRole::SuperAdmin), 'central')
            ->post(route('central.tenants.store'), $this->payload('!!!', 'acme', 'wizard-secret-password'));

        $response->assertRedirect(route('central.tenants.create'));
        $response->assertSessionHas('wizard_step', 'details');
        $response->assertSessionHasErrors(['name' => 'The name must produce a tenant id of 1 to 50 characters.']);

        $old = session()->getOldInput();

        $this->assertIsArray($old);
        $this->assertArrayNotHasKey('password', $old['admin'] ?? []);
        $this->assertStringNotContainsString('wizard-secret-password', json_encode(session()->all()));
        $this->assertSame(0, Tenant::query()->count());
    }

    public function test_an_error_on_a_later_step_returns_to_that_step(): void
    {
        $payload = $this->payload();
        $payload['admin']['email'] = 'not-an-email';

        $response = $this->actingAs($this->admin(CentralRole::SuperAdmin), 'central')
            ->post(route('central.tenants.store'), $payload);

        $response->assertRedirect(route('central.tenants.create'));
        $response->assertSessionHas('wizard_step', 'admin');
        $response->assertSessionHasErrors(['admin.email']);
        $this->assertSame(0, Tenant::query()->count());
    }

    public function test_an_unknown_step_is_rejected(): void
    {
        $this->actingAs($this->admin(CentralRole::SuperAdmin), 'central')
            ->postJson(route('central.tenants.create.validate'), [
                'step' => 'billing',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('step');
    }

    public function test_the_branding_step_rejects_a_bad_colour(): void
    {
        $this->actingAs($this->admin(CentralRole::SuperAdmin), 'central')
            ->postJson(route('central.tenants.create.validate'), [
                'step' => 'branding',
                'branding' => [
                    'app_name' => 'Acme Desk',
                    'primary_color' => 'blue',
                    'accent_color' => '#F59E0B',
                    'support_email' => '',
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['branding.primary_color']);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(string $name = 'Acme Corp', string $label = 'acme', string $password = 'password'): array
    {
        return [
            'name' => $name,
            'domains' => [
                ['type' => 'subdomain', 'label' => $label, 'is_primary' => true],
                ['type' => 'custom', 'domain' => 'acme.example.com', 'is_primary' => false],
            ],
            'admin' => [
                'name' => 'Ada',
                'email' => 'ada@acme.test',
                'password' => $password,
                'password_confirmation' => $password,
            ],
            'branding' => [
                'app_name' => 'Acme Desk',
                'primary_color' => '#112233',
                'accent_color' => '#abcdef',
                'support_email' => 'help@acme.test',
            ],
        ];
    }

    private function databaseExists(string $database): bool
    {
        if (! str_starts_with($database, 'wl_test_')) {
            throw new RuntimeException("Refusing to inspect database [{$database}].");
        }

        $row = DB::selectOne(
            'select SCHEMA_NAME from information_schema.SCHEMATA where SCHEMA_NAME = ?',
            [$database],
        );

        return $row !== null;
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
