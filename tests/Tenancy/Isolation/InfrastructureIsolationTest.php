<?php

namespace Tests\Tenancy\Isolation;

use App\Jobs\ImportContactsJob;
use Illuminate\Cache\ArrayStore;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Stancl\Tenancy\CacheManager;
use Tests\Tenancy\RemovesTenantImportFiles;

/**
 * Storage paths and queue payloads.
 *
 * phpunit.tenancy.xml sets CACHE_STORE to array. Laravel's array store
 * supports tags, and a Cache facade call inside a tenant does not throw.
 * Stancl still tags that call. Each tenancy bootstrap builds a new array
 * store, so those tagged keys are not one shared store. RedisIsolationTest
 * is the case that reads two tenants' tags from one Redis database.
 */
class InfrastructureIsolationTest extends IsolationTestCase
{
    use RemovesTenantImportFiles;

    public function test_an_array_store_facade_write_inside_a_tenant_does_not_throw(): void
    {
        $this->assertSame('array', config('cache.default'));
        $this->tenants();

        $this->acme->run(function () {
            $this->assertInstanceOf(CacheManager::class, $this->app['cache']);
            $this->assertInstanceOf(ArrayStore::class, Cache::getStore());
            $this->assertTrue(Cache::supportsTags());

            Cache::put('marker', 'from-acme', 60);

            $this->assertSame('from-acme', Cache::get('marker'));
        });
    }

    public function test_the_local_disk_writes_into_the_tenant_directory(): void
    {
        $this->trackTenantStorage('acme');
        $this->trackTenantStorage('globex');
        $this->tenants();

        $acmePath = $this->acme->run(function () {
            Storage::disk('local')->put('isolation/note.txt', 'acme-bytes');
            $path = Storage::disk('local')->path('isolation/note.txt');
            $this->rememberImportFile($path);
            $this->assertSame('acme-bytes', Storage::disk('local')->get('isolation/note.txt'));

            return $path;
        });

        $globexPath = $this->globex->run(function () {
            Storage::disk('local')->put('isolation/note.txt', 'globex-bytes');
            $path = Storage::disk('local')->path('isolation/note.txt');
            $this->rememberImportFile($path);
            $this->assertSame('globex-bytes', Storage::disk('local')->get('isolation/note.txt'));

            return $path;
        });

        $this->assertNotSame($acmePath, $globexPath);
        $this->assertStringContainsString('tenantacme', $acmePath);
        $this->assertStringContainsString('tenantglobex', $globexPath);
        $this->assertSame('acme-bytes', file_get_contents($acmePath));
        $this->assertSame('globex-bytes', file_get_contents($globexPath));

        $this->acme->run(function () {
            $this->assertSame('acme-bytes', Storage::disk('local')->get('isolation/note.txt'));
        });
        $this->globex->run(function () {
            $this->assertSame('globex-bytes', Storage::disk('local')->get('isolation/note.txt'));
        });
    }

    public function test_a_queued_job_payload_carries_the_tenant_id(): void
    {
        $this->tenants();
        $this->useCentralQueue();

        $this->acme->run(function () {
            ImportContactsJob::dispatch(0);
        });
        $this->globex->run(function () {
            ImportContactsJob::dispatch(0);
        });

        $this->leaveTenant();

        $payloads = DB::connection($this->centralConnection())->table('jobs')->orderBy('id')->pluck('payload');

        $this->assertCount(2, $payloads);
        $this->assertStringContainsString('"tenant_id":"acme"', (string) $payloads[0]);
        $this->assertStringContainsString('"tenant_id":"globex"', (string) $payloads[1]);
        $this->assertStringNotContainsString('"tenant_id":"globex"', (string) $payloads[0]);
        $this->assertStringNotContainsString('"tenant_id":"acme"', (string) $payloads[1]);
    }
}
