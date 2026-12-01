<?php

namespace Tests\Tenancy;

use App\Enums\TenantRole;
use App\Enums\TenantStatus;
use App\Models\Domain;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Stancl\Tenancy\Jobs\MigrateDatabase;
use Tests\TestCase;

/**
 * MySQL tests for tenant databases. Creating a database commits implicitly,
 * so this case migrates with migrate:fresh instead of a transaction.
 */
abstract class TenantTestCase extends TestCase
{
    use DatabaseMigrations;

    /** @var list<string> */
    protected array $tenantIds = [];

    protected function expectedDatabase(): string
    {
        return 'platform_central_test';
    }

    protected function refuseUnsafeDatabase($app): void
    {
        parent::refuseUnsafeDatabase($app);

        $default = $app['config']->get('database.default');

        if ($default !== 'mysql') {
            throw new RuntimeException("Refusing to run tenancy tests on [{$default}].");
        }

        $prefix = (string) $app['config']->get('tenancy.database.prefix');

        if ($prefix !== 'wl_test_') {
            throw new RuntimeException("Refusing to run tenancy tests with tenant prefix [{$prefix}].");
        }
    }

    protected function tearDown(): void
    {
        if (isset($this->app)) {
            $this->deleteCreatedTenants();

            // tenants:migrate leaves the migrator on the tenant connection.
            $this->app['migrator']->setConnection(config('database.default'));
        }

        parent::tearDown();
    }

    /**
     * @param  array{name?: string, email?: string, password?: string, role?: TenantRole}  $admin
     */
    protected function createTenant(string $id, string $domain, array $admin = []): Tenant
    {
        if ($id === '' || strlen($id) > 50) {
            throw new RuntimeException('Tenant ids must be 1 to 50 characters.');
        }

        $tenant = Tenant::create([
            'id' => $id,
            'name' => $id,
            'status' => TenantStatus::Active,
        ]);
        $this->tenantIds[] = $id;

        // The TenantCreated pipeline no longer creates the database.
        // A test that needs a ready tenant builds it here. The wizard
        // uses ProvisionTenantJob instead.
        $this->createTenantDatabase($tenant);

        $tenant->domains()->create([
            'domain' => $domain,
            'is_primary' => true,
        ]);

        $tenant->run(function () use ($admin) {
            User::factory()->create([
                'name' => $admin['name'] ?? 'Admin',
                'email' => $admin['email'] ?? 'admin@example.com',
                'password' => $admin['password'] ?? 'password',
                'role' => $admin['role'] ?? TenantRole::Admin,
            ]);
        });

        return $tenant;
    }

    /**
     * The first user stands in for the owner ProvisionTenantJob would mark.
     * A tenant that already has an owner is left alone.
     */
    protected function markOwner(Tenant $tenant): int
    {
        return (int) $tenant->run(function () {
            $existing = User::query()->where('is_owner', true)->orderBy('id')->first();

            if ($existing instanceof User) {
                return $existing->getKey();
            }

            $admin = User::query()->orderBy('id')->firstOrFail();
            $admin->is_owner = true;
            $admin->save();

            return $admin->getKey();
        });
    }

    protected function createTenantDatabase(Tenant $tenant): void
    {
        $name = $tenant->database()->getName();

        if (! str_starts_with($name, 'wl_test_')) {
            throw new RuntimeException("Refusing to keep tenant database [{$name}].");
        }

        $manager = $tenant->database()->manager();

        if (! $manager->databaseExists($name)) {
            $manager->createDatabase($tenant);
        }

        (new MigrateDatabase($tenant))->handle();
    }

    /**
     * Send the login response's session cookie unchanged on the next request.
     */
    protected function replaySession(TestResponse $response): static
    {
        $cookie = $response->getCookie(config('session.cookie'), false);

        if ($cookie === null) {
            throw new RuntimeException('The response did not set a session cookie.');
        }

        $this->flushSession();
        $this->app['auth']->forgetGuards();

        return $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue());
    }

    /**
     * The dashboard URL for this email on this tenant host.
     * An admin is /admin. A user is /app.
     */
    protected function tenantAreaHome(string $domain, string $email): string
    {
        $tenant = Domain::query()->where('domain', $domain)->firstOrFail()->tenant;
        $role = $tenant->run(fn () => User::query()->where('email', $email)->value('role'));
        $area = ($role === TenantRole::Admin->value || $role === TenantRole::Admin) ? 'admin' : 'app';

        return 'http://'.$domain.'/'.$area;
    }

    protected function deleteCreatedTenants(): void
    {
        if (tenancy()->initialized) {
            tenancy()->end();
        }

        foreach ($this->tenantIds as $id) {
            $tenant = Tenant::query()->find($id);

            if ($tenant === null) {
                continue;
            }

            $name = $tenant->database()->getName();

            if (! str_starts_with($name, 'wl_test_')) {
                throw new RuntimeException("Refusing to drop [{$name}].");
            }

            $tenant->delete();
        }
    }
}
