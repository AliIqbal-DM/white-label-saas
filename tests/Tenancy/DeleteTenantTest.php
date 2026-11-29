<?php

namespace Tests\Tenancy;

use App\Actions\Tenants\CreateTenant;
use App\Actions\Tenants\DeleteTenant;
use App\Models\Domain;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class DeleteTenantTest extends TenantTestCase
{
    protected function tearDown(): void
    {
        if (isset($this->app)) {
            $this->deleteCreatedTenants();
            DB::statement('DROP DATABASE IF EXISTS `wl_test_acme_corp`');
        }

        parent::tearDown();
    }

    public function test_delete_requires_the_exact_name_and_drops_the_database(): void
    {
        $tenant = app(CreateTenant::class)(
            'Acme Corp',
            [
                ['domain' => 'acme.platform.test', 'is_primary' => true],
                ['domain' => 'acme.example.com', 'is_primary' => false],
            ],
            [
                'name' => 'Ada',
                'email' => 'ada@acme.test',
                'password' => 'password',
            ],
        );
        $this->tenantIds[] = 'acme_corp';

        try {
            app(DeleteTenant::class)($tenant, 'acme corp');
            $this->fail('A mismatched name should not delete the tenant.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('name', $exception->errors());
        }

        $this->assertNotNull(Tenant::query()->find('acme_corp'));
        $this->assertTrue($this->databaseExists('wl_test_acme_corp'));

        app(DeleteTenant::class)($tenant, 'Acme Corp');

        $this->assertNull(Tenant::query()->find('acme_corp'));
        $this->assertSame(0, Domain::query()->where('tenant_id', 'acme_corp')->count());
        $this->assertFalse($this->databaseExists('wl_test_acme_corp'));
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
}
