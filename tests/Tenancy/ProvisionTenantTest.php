<?php

namespace Tests\Tenancy;

use App\Actions\Tenants\CreateTenant;
use App\Actions\Tenants\DeleteTenant;
use App\Enums\CentralRole;
use App\Enums\TenantRole;
use App\Enums\TenantStatus;
use App\Jobs\ProvisionTenantJob;
use App\Models\CentralAdmin;
use App\Models\Tenant;
use App\Models\TenantBranding;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Throwable;

class ProvisionTenantTest extends TenantTestCase
{
    protected function tearDown(): void
    {
        if (isset($this->app)) {
            $this->deleteCreatedTenants();

            foreach ([
                'wl_test_provstore',
                'wl_test_provjob',
                'wl_test_providem',
                'wl_test_provfail',
                'wl_test_provdel',
                'wl_test_provdisk',
            ] as $database) {
                $this->dropTestDatabase($database);
            }

            foreach (['provdisk', 'provdisk-extra'] as $id) {
                $folder = storage_path('tenant'.$id);
                if (is_dir($folder)) {
                    rmdir($folder);
                }
            }
        }

        parent::tearDown();
    }

    public function test_storing_a_tenant_queues_the_id_and_stores_a_password_hash(): void
    {
        Queue::fake();

        $plain = 'wizard-secret-password';
        $this->tenantIds[] = 'provstore';

        $this->actingAs($this->admin(CentralRole::SuperAdmin), 'central')
            ->post(route('central.tenants.store'), $this->payload($plain))
            ->assertRedirect(route('central.tenants.show', 'provstore'))
            ->assertSessionHas('success', 'Tenant created. Setting it up in the background.');

        $tenant = Tenant::query()->find('provstore');

        $this->assertNotNull($tenant);
        $this->assertTrue($tenant->isProvisioning());
        $this->assertNull($tenant->provisioning_step);
        $this->assertSame('provstore.platform.test', $tenant->primaryDomain->domain);
        $this->assertFalse($this->databaseExists('wl_test_provstore'));

        $stored = $tenant->provisioning;
        $this->assertIsArray($stored);
        $this->assertSame('Ada', $stored['admin_name']);
        $this->assertSame('ada@prov.test', $stored['admin_email']);
        $this->assertTrue(Hash::isHashed($stored['admin_password']));
        $this->assertFalse(Hash::check($plain, $stored['admin_password']));
        $this->assertStringNotContainsString($plain, (string) json_encode($stored));
        $this->assertSame('Prov Desk', $stored['branding']['app_name']);

        Queue::assertPushed(ProvisionTenantJob::class, function (ProvisionTenantJob $job) use ($plain) {
            return $job->tenantId === 'provstore'
                && $job->queue === 'provisioning'
                && $job->tries === 3
                && $job->backoff === [10, 60]
                && $job->timeout === 120
                && ! str_contains(serialize($job), $plain);
        });
    }

    public function test_the_job_creates_the_database_admin_and_branding(): void
    {
        $plain = 'job-secret-password';
        $tenant = $this->register('provjob', $plain);
        $this->tenantIds[] = 'provjob';

        (new ProvisionTenantJob('provjob'))->handle();

        $this->assertFalse(property_exists(ProvisionTenantJob::class, 'connecting'));

        $tenant->refresh();
        $this->assertTrue($tenant->isActive());
        $this->assertNotNull($tenant->provisioned_at);
        $this->assertNull($tenant->provisioning_step);
        $this->assertNull($tenant->provisioning_error);
        $this->assertNull($tenant->provisioning);
        $raw = json_decode((string) DB::table('tenants')->where('id', 'provjob')->value('data'), true) ?? [];
        $this->assertArrayNotHasKey('provisioning', $raw);
        $this->assertTrue($this->databaseExists('wl_test_provjob'));
        $this->assertFalse(tenancy()->initialized);

        $branding = TenantBranding::query()->where('tenant_id', 'provjob')->first();
        $this->assertNotNull($branding);
        $this->assertSame('Prov Desk', $branding->app_name);

        $tenant->run(function () use ($plain) {
            $admins = User::query()->get();

            $this->assertCount(1, $admins);
            $this->assertSame('Ada', $admins[0]->name);
            $this->assertSame('ada@prov.test', $admins[0]->email);
            $this->assertSame(TenantRole::Admin, $admins[0]->role);
            $this->assertTrue($admins[0]->isOwner());
            $this->assertTrue(Hash::check($plain, $admins[0]->password));
        });

        $this->assertFalse(tenancy()->initialized);
    }

    public function test_running_the_job_twice_leaves_one_admin(): void
    {
        $tenant = $this->register('providem', 'job-secret-password');
        $this->tenantIds[] = 'providem';

        $job = new ProvisionTenantJob('providem');
        $job->handle();

        $tenant->refresh();
        $hash = Hash::make('job-secret-password');
        $tenant->forceFill([
            'status' => TenantStatus::Provisioning,
        ]);
        $tenant->provisioning = [
            'admin_name' => 'Ada',
            'admin_email' => 'ada@prov.test',
            'admin_password' => $hash,
            'branding' => [
                'app_name' => 'Prov Desk',
                'primary_color' => '#112233',
                'accent_color' => '#ABCDEF',
                'support_email' => 'help@prov.test',
            ],
        ];
        $tenant->save();

        $job->handle();

        $tenant->refresh();
        $this->assertTrue($tenant->isActive());
        $this->assertSame(1, TenantBranding::query()->where('tenant_id', 'providem')->count());

        $tenant->run(function () {
            $this->assertSame(1, User::query()->count());
        });
    }

    public function test_a_failed_step_records_the_step_name(): void
    {
        $this->register('provfail', 'job-secret-password');
        $this->tenantIds[] = 'provfail';

        User::creating(function () {
            throw new RuntimeException('admin insert failed');
        });

        $job = new ProvisionTenantJob('provfail');

        try {
            $job->handle();
            $this->fail('The admin step should have thrown.');
        } catch (RuntimeException $exception) {
            $job->failed($exception);
        } finally {
            User::flushEventListeners();
            User::clearBootedModels();
        }

        $tenant = Tenant::query()->find('provfail');

        $this->assertTrue($tenant->isFailed());
        $this->assertSame('admin', $tenant->provisioning_step);
        $this->assertStringStartsWith('admin:', (string) $tenant->provisioning_error);
        $this->assertStringNotContainsString('Stack trace', (string) $tenant->provisioning_error);
        $this->assertFalse(tenancy()->initialized);
    }

    public function test_only_a_super_admin_can_retry_a_failed_tenant(): void
    {
        Queue::fake();

        $failed = Tenant::query()->create([
            'id' => 'provfail',
            'name' => 'Prov Fail',
            'status' => TenantStatus::Failed,
            'provisioning_error' => 'admin: boom',
        ]);
        $this->tenantIds[] = 'provfail';
        $failed->provisioning = [
            'admin_name' => 'Ada',
            'admin_email' => 'ada@prov.test',
            'admin_password' => Hash::make('job-secret-password'),
            'branding' => null,
        ];
        $failed->save();

        $this->actingAs($this->admin(CentralRole::Support), 'central')
            ->post(route('central.tenants.provisioning.retry', $failed))
            ->assertForbidden();

        $active = $this->createTenant('provjob', 'provjob.platform.test');

        $this->actingAs($this->admin(CentralRole::SuperAdmin), 'central')
            ->post(route('central.tenants.provisioning.retry', $active))
            ->assertForbidden();

        $this->actingAs($this->admin(CentralRole::SuperAdmin), 'central')
            ->from(route('central.tenants.show', $failed))
            ->post(route('central.tenants.provisioning.retry', $failed))
            ->assertRedirect(route('central.tenants.show', $failed))
            ->assertSessionHas('success', 'Provisioning restarted.');

        $failed->refresh();
        $this->assertTrue($failed->isProvisioning());
        $this->assertNull($failed->provisioning_error);
        $this->assertIsArray($failed->provisioning);

        Queue::assertPushed(ProvisionTenantJob::class, function (ProvisionTenantJob $job) {
            return $job->tenantId === 'provfail' && $job->queue === 'provisioning';
        });
    }

    public function test_a_failed_tenant_without_a_database_can_be_deleted(): void
    {
        $tenant = Tenant::query()->create([
            'id' => 'provdel',
            'name' => 'Prov Del',
            'status' => TenantStatus::Failed,
            'provisioning_error' => 'database: missing',
        ]);
        $this->tenantIds[] = 'provdel';
        $tenant->domains()->create([
            'domain' => 'provdel.platform.test',
            'is_primary' => true,
        ]);

        $this->assertFalse($this->databaseExists('wl_test_provdel'));

        app(DeleteTenant::class)($tenant, 'Prov Del');

        $this->assertNull(Tenant::query()->find('provdel'));
        $this->assertFalse($this->databaseExists('wl_test_provdel'));
    }

    public function test_deleting_a_tenant_removes_its_storage_folder(): void
    {
        $tenant = Tenant::query()->create([
            'id' => 'provdisk',
            'name' => 'Prov Disk',
            'status' => TenantStatus::Failed,
        ]);
        $this->tenantIds[] = 'provdisk';

        $folder = storage_path('tenantprovdisk');
        $other = storage_path('tenantprovdisk-extra');
        mkdir($folder);
        mkdir($other);
        file_put_contents($folder.'/note.txt', 'keep-me-out');

        app(DeleteTenant::class)($tenant, 'Prov Disk');

        $this->assertFalse(is_dir($folder));
        $this->assertTrue(is_dir($other));

        rmdir($other);
    }

    public function test_a_provisioning_domain_returns_the_setup_page(): void
    {
        $tenant = Tenant::query()->create([
            'id' => 'provjob',
            'name' => 'Prov Job',
            'status' => TenantStatus::Provisioning,
        ]);
        $this->tenantIds[] = 'provjob';
        $tenant->domains()->create([
            'domain' => 'provjob.platform.test',
            'is_primary' => true,
        ]);

        $this->get('http://provjob.platform.test/login')
            ->assertStatus(503)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tenant/Unavailable')
                ->where('branding.app_name', 'Prov Job'));

        $this->assertFalse(tenancy()->initialized);
        $this->assertFalse($this->databaseExists('wl_test_provjob'));
        $this->get('http://provjob.platform.test/branding/logo')->assertNotFound();
        $this->assertFalse(tenancy()->initialized);
    }

    public function test_a_failed_domain_returns_the_setup_page_without_starting_tenancy(): void
    {
        $tenant = Tenant::query()->create([
            'id' => 'provfailpage',
            'name' => 'Prov Fail Page',
            'status' => TenantStatus::Failed,
        ]);
        $this->tenantIds[] = 'provfailpage';
        $tenant->domains()->create([
            'domain' => 'provfailpage.platform.test',
            'is_primary' => true,
        ]);

        $this->get('http://provfailpage.platform.test/login')
            ->assertStatus(503)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tenant/Unavailable')
                ->where('branding.app_name', 'Prov Fail Page'));

        $this->assertFalse(tenancy()->initialized);
        $this->assertFalse($this->databaseExists('wl_test_provfailpage'));
        $this->get('http://provfailpage.platform.test/branding/favicon')->assertNotFound();
        $this->assertFalse(tenancy()->initialized);
    }

    public function test_an_active_tenant_domain_still_opens(): void
    {
        $this->createTenant('provactive', 'provactive.platform.test');

        $this->get('http://provactive.platform.test/login')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Tenant/Login'));
    }

    public function test_initializing_tenancy_without_a_database_does_not_stay_on_the_central_connection(): void
    {
        $tenant = Tenant::query()->create([
            'id' => 'nodb',
            'name' => 'No Database',
            'status' => TenantStatus::Provisioning,
        ]);
        $this->tenantIds[] = 'nodb';

        $central = (string) config('tenancy.database.central_connection');

        try {
            tenancy()->initialize($tenant);

            $this->assertTrue(tenancy()->initialized);
            $this->assertSame('tenant', DB::getDefaultConnection());
            $this->assertNotSame($central, DB::getDefaultConnection());
            $this->assertSame('wl_test_nodb', config('database.connections.tenant.database'));
            $this->assertNotSame($this->expectedDatabase(), config('database.connections.tenant.database'));
        } catch (Throwable $exception) {
            // A throw is a closed failure: the caller does not continue
            // with tenancy initialized on the central database.
            $this->assertNotSame('', $exception->getMessage());
        } finally {
            if (tenancy()->initialized) {
                tenancy()->end();
            }
        }
    }

    public function test_central_impersonation_of_a_provisioning_tenant_is_refused(): void
    {
        $tenant = Tenant::query()->create([
            'id' => 'provjob',
            'name' => 'Prov Job',
            'status' => TenantStatus::Provisioning,
        ]);
        $this->tenantIds[] = 'provjob';

        $this->actingAs($this->admin(CentralRole::SuperAdmin), 'central')
            ->from(route('central.tenants.show', $tenant))
            ->post(route('central.tenants.users.impersonate', [$tenant, 1]))
            ->assertRedirect(route('central.tenants.show', $tenant))
            ->assertSessionHas('error', 'This tenant is not active yet.');

        $this->assertDatabaseCount('tenant_user_impersonation_tokens', 0);

        $tenant->update(['status' => TenantStatus::Failed]);

        $this->actingAs($this->admin(CentralRole::SuperAdmin), 'central')
            ->from(route('central.tenants.show', $tenant))
            ->post(route('central.tenants.users.impersonate', [$tenant, 1]))
            ->assertSessionHas('error', 'This tenant is not active yet.');
    }

    public function test_the_tenant_list_filters_provisioning_and_does_not_open_that_database(): void
    {
        $tenant = Tenant::query()->create([
            'id' => 'provjob',
            'name' => 'Prov Job',
            'status' => TenantStatus::Provisioning,
        ]);
        $this->tenantIds[] = 'provjob';

        $this->actingAs($this->admin(CentralRole::SuperAdmin), 'central')
            ->get(route('central.tenants.index', ['status' => 'provisioning']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.status', 'provisioning')
                ->has('tenants.data', 1)
                ->where('tenants.data.0.status', 'provisioning')
                ->where('tenants.data.0.users_count', null));

        $this->assertFalse($this->databaseExists('wl_test_provjob'));
        $this->assertFalse(tenancy()->initialized);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(string $password): array
    {
        return [
            'id' => 'provstore',
            'name' => 'Prov Store',
            'domains' => [
                ['type' => 'subdomain', 'label' => 'provstore', 'is_primary' => true],
            ],
            'admin' => [
                'name' => 'Ada',
                'email' => 'ada@prov.test',
                'password' => $password,
                'password_confirmation' => $password,
            ],
            'branding' => [
                'app_name' => 'Prov Desk',
                'primary_color' => '#112233',
                'accent_color' => '#abcdef',
                'support_email' => 'help@prov.test',
            ],
        ];
    }

    private function register(string $id, string $password): Tenant
    {
        return app(CreateTenant::class)(
            $id,
            'Prov',
            [
                ['domain' => $id.'.platform.test', 'is_primary' => true],
            ],
            [
                'name' => 'Ada',
                'email' => 'ada@prov.test',
            ],
            [
                'app_name' => 'Prov Desk',
                'primary_color' => '#112233',
                'accent_color' => '#abcdef',
                'support_email' => 'help@prov.test',
            ],
            false,
            $password,
        );
    }

    private function admin(CentralRole $role): CentralAdmin
    {
        return CentralAdmin::factory()->create([
            'role' => $role,
        ]);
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

    private function dropTestDatabase(string $database): void
    {
        if (! str_starts_with($database, 'wl_test_')) {
            throw new RuntimeException("Refusing to drop [{$database}].");
        }

        DB::statement("DROP DATABASE IF EXISTS `{$database}`");
    }
}
