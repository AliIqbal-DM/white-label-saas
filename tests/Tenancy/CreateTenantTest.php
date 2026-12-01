<?php

namespace Tests\Tenancy;

use App\Actions\Tenants\CreateTenant;
use App\Enums\TenantRole;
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

            foreach (['wl_test_acme', 'wl_test_acme-desk', 'wl_test_acme-corp'] as $database) {
                $this->dropTestDatabase($database);
            }
        }

        parent::tearDown();
    }

    public function test_it_creates_the_tenant_its_domains_and_an_admin_who_can_log_in(): void
    {
        $tenant = app(CreateTenant::class)(
            'acme-desk',
            'Acme Corp',
            [
                ['domain' => 'acme.platform.test', 'is_primary' => true],
                ['domain' => ' Acme.Example.COM ', 'is_primary' => false],
            ],
            [
                'name' => 'Ada',
                'email' => 'ada@acme.test',
            ],
            null,
            true,
            'password',
        );
        $this->tenantIds[] = 'acme-desk';

        $this->assertSame('acme-desk', $tenant->getKey());
        $this->assertSame('Acme Corp', $tenant->name);
        $this->assertTrue($tenant->isActive());
        $this->assertNull($tenant->suspended_at);

        $raw = DB::table('tenants')->where('id', 'acme-desk')->first();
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
        ])->assertRedirect(route('tenant.admin.dashboard'));

        $this->assertAuthenticated('tenant');
    }

    public function test_a_failure_while_provisioning_marks_the_tenant_failed(): void
    {
        User::creating(function () {
            throw new RuntimeException('forced failure after the database was created');
        });

        $this->tenantIds[] = 'acme';

        try {
            app(CreateTenant::class)(
                'acme',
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
        } catch (RuntimeException $exception) {
            $this->assertSame('forced failure after the database was created', $exception->getMessage());
        } finally {
            User::flushEventListeners();
            User::clearBootedModels();
        }

        $tenant = Tenant::query()->find('acme');

        $this->assertNotNull($tenant);
        $this->assertTrue($tenant->isFailed());
        $this->assertStringStartsWith('admin:', (string) $tenant->provisioning_error);
    }

    public function test_an_existing_id_is_rejected_before_a_database_is_created(): void
    {
        $this->createTenant('taken-id', 'taken.platform.test');

        try {
            app(CreateTenant::class)(
                'taken-id',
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
            $this->assertArrayHasKey('id', $exception->errors());
        }

        $this->assertSame(1, Tenant::query()->count());
        $this->assertFalse($this->databaseExists('wl_test_acme-corp'));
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
