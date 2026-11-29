<?php

namespace Tests\Tenancy;

use App\Actions\Tenants\CreateTenant;
use App\Enums\TenantRole;
use App\Exceptions\TenantProvisioningException;
use App\Models\Domain;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class CreateTenantTest extends TenantTestCase
{
    protected function tearDown(): void
    {
        if (isset($this->app)) {
            $this->deleteCreatedTenants();

            foreach (['wl_test_acme', 'wl_test_acme_corp', 'wl_test_dev_co'] as $database) {
                $this->dropTestDatabase($database);
            }
        }

        parent::tearDown();
    }

    public function test_it_creates_the_tenant_its_domains_and_an_admin_who_can_log_in(): void
    {
        $tenant = app(CreateTenant::class)(
            'Acme Corp',
            [
                ['domain' => 'acme.platform.test', 'is_primary' => true],
                ['domain' => ' Acme.Example.COM ', 'is_primary' => false],
            ],
            [
                'name' => 'Ada',
                'email' => 'ada@acme.test',
                'password' => 'password',
            ],
        );
        $this->tenantIds[] = 'acme_corp';

        $this->assertSame('acme_corp', $tenant->getKey());
        $this->assertSame('Acme Corp', $tenant->name);
        $this->assertTrue($tenant->isActive());
        $this->assertNull($tenant->suspended_at);

        $raw = DB::table('tenants')->where('id', 'acme_corp')->first();
        $data = json_decode($raw->data ?? 'null', true) ?? [];

        $this->assertSame('Acme Corp', $raw->name);
        $this->assertSame('active', $raw->status);
        $this->assertArrayNotHasKey('name', $data);
        $this->assertArrayNotHasKey('status', $data);
        $this->assertArrayNotHasKey('suspended_at', $data);

        $this->assertCount(2, $tenant->domains);
        $this->assertCount(1, $tenant->domains->where('is_primary', true));
        $this->assertSame('acme.platform.test', $tenant->primaryDomain->domain);
        $this->assertTrue($tenant->primaryDomain->isSubdomain());
        $this->assertFalse($tenant->domains->firstWhere('domain', 'acme.example.com')->isSubdomain());

        $tenant->run(function () {
            $admin = User::query()->where('email', 'ada@acme.test')->first();

            $this->assertNotNull($admin);
            $this->assertSame('Ada', $admin->name);
            $this->assertSame(TenantRole::Admin, $admin->role);
        });

        $this->post('http://acme.platform.test/login', [
            'email' => 'ada@acme.test',
            'password' => 'password',
        ])->assertRedirect(route('tenant.dashboard'));

        $this->assertAuthenticated('tenant');
    }

    public function test_a_failure_after_the_database_exists_removes_the_tenant(): void
    {
        User::creating(function () {
            throw new RuntimeException('forced failure after the database was created');
        });

        $this->tenantIds[] = 'acme';

        try {
            app(CreateTenant::class)(
                'Acme',
                [
                    ['domain' => 'acme.platform.test', 'is_primary' => true],
                ],
                [
                    'name' => 'Ada',
                    'email' => 'ada@acme.test',
                    'password' => 'password',
                ],
            );
            $this->fail('Provisioning should have failed.');
        } catch (TenantProvisioningException $exception) {
            $this->assertSame('The tenant could not be created.', $exception->getMessage());
            $this->assertInstanceOf(RuntimeException::class, $exception->getPrevious());
        }

        $this->assertNull(Tenant::query()->find('acme'));
        $this->assertSame(0, Domain::query()->count());
        $this->assertFalse($this->databaseExists('wl_test_acme'));
    }

    public function test_an_existing_id_is_rejected_before_a_database_is_created(): void
    {
        $this->createTenant('acme_corp', 'taken.platform.test');

        try {
            app(CreateTenant::class)(
                'Acme Corp',
                [
                    ['domain' => 'acme.platform.test', 'is_primary' => true],
                ],
                [
                    'name' => 'Ada',
                    'email' => 'ada@acme.test',
                    'password' => 'password',
                ],
            );
            $this->fail('A duplicate tenant id should fail validation.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('name', $exception->errors());
        }

        $this->assertSame(1, Tenant::query()->count());
        $this->assertFalse($this->databaseExists('wl_test_acme'));
    }

    public function test_the_dev_command_creates_a_primary_domain(): void
    {
        $this->artisan('tenant:create-dev', [
            'name' => 'Dev Co',
            'domain' => 'dev.platform.test',
        ])->assertSuccessful();

        $this->tenantIds[] = 'dev_co';

        $tenant = Tenant::query()->find('dev_co');

        $this->assertSame('Dev Co', $tenant->name);
        $this->assertSame('dev.platform.test', $tenant->primaryDomain->domain);
        $this->assertTrue($tenant->primaryDomain->is_primary);

        $tenant->run(function () {
            $this->assertTrue(User::query()->where('email', 'admin@example.com')->exists());
        });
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

    private function dropTestDatabase(string $database): void
    {
        if (! str_starts_with($database, 'wl_test_')) {
            throw new RuntimeException("Refusing to drop [{$database}].");
        }

        DB::statement("DROP DATABASE IF EXISTS `{$database}`");
    }
}
