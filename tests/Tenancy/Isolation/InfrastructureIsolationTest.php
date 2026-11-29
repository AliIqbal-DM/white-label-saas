<?php

namespace Tests\Tenancy\Isolation;

use App\Jobs\ImportContactsJob;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Tenancy\RemovesTenantImportFiles;

/**
 * Cache facade tagging needs Redis. The array store used by the rest of
 * this suite cannot apply Stancl's tenant tags, so that case lives in
 * RedisIsolationTest.
 */
class InfrastructureIsolationTest extends IsolationTestCase
{
    use RemovesTenantImportFiles;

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
