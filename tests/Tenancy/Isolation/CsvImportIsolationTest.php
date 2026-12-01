<?php

namespace Tests\Tenancy\Isolation;

use App\Enums\ImportStatus;
use App\Jobs\ImportContactsJob;
use App\Models\Contact;
use App\Models\ContactImport;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Tenancy\RemovesTenantImportFiles;

class CsvImportIsolationTest extends IsolationTestCase
{
    use RemovesTenantImportFiles;

    public function test_an_acme_upload_creates_contacts_only_in_acme_and_deletes_the_file(): void
    {
        $this->trackTenantStorage('acme');
        $this->trackTenantStorage('globex');
        $this->tenants();
        $this->useCentralQueue();

        $login = $this->login('acme.platform.test', 'ada@acme.test');

        $this->replaySession($login)->post('http://acme.platform.test/admin/imports', [
            'file' => UploadedFile::fake()->createWithContent(
                'people.csv',
                "name,email\nAda,ada-import@acme.test\n",
            ),
        ])->assertRedirect();

        $path = $this->acme->run(function () {
            $import = ContactImport::query()->firstOrFail();
            $this->assertSame('people.csv', $import->original_filename);
            $absolute = Storage::disk('local')->path($import->stored_path);
            $this->assertStringContainsString('tenantacme', $absolute);
            $this->assertFileExists($absolute);
            $this->rememberImportFile($absolute);

            return $absolute;
        });

        $this->leaveTenant();
        $this->assertFalse(tenancy()->initialized);
        $this->assertStringContainsString('"tenant_id":"acme"', (string) $this->jobPayloads()->first());

        $this->workQueue();

        $this->assertFileDoesNotExist($path);

        $this->acme->run(function () {
            $this->assertSame(['ada-import@acme.test'], Contact::query()->pluck('email')->all());
            $this->assertSame(ImportStatus::Completed, ContactImport::query()->firstOrFail()->status);
        });

        $this->globex->run(function () {
            $this->assertSame(0, Contact::query()->count());
            $this->assertSame(0, ContactImport::query()->count());
        });
    }

    public function test_two_imports_processed_back_to_back_stay_in_their_own_databases(): void
    {
        $this->trackTenantStorage('acme');
        $this->trackTenantStorage('globex');
        $this->tenants();
        $this->useCentralQueue();

        $this->queueImport($this->acme, 'acme', "name,email\nAda,ada@acme.test\n");
        $this->queueImport($this->globex, 'globex', "name,email\nGrace,grace@globex.test\n");

        $payloads = $this->jobPayloads();
        $this->assertCount(2, $payloads);
        $this->assertStringContainsString('"tenant_id":"acme"', (string) $payloads[0]);
        $this->assertStringContainsString('"tenant_id":"globex"', (string) $payloads[1]);

        $seen = [];
        Event::listen(JobProcessing::class, function () use (&$seen) {
            $seen[] = tenancy()->initialized ? (string) tenant()->getTenantKey() : null;
        });

        $this->workQueue();

        $this->assertSame(['acme', 'globex'], $seen);
        $this->assertFalse(tenancy()->initialized);

        $this->acme->run(function () {
            $this->assertSame(['ada@acme.test'], Contact::query()->pluck('email')->all());
        });
        $this->globex->run(function () {
            $this->assertSame(['grace@globex.test'], Contact::query()->pluck('email')->all());
        });
    }

    public function test_a_job_started_with_no_tenant_initialized_restores_that_tenant(): void
    {
        $this->trackTenantStorage('acme');
        $this->tenants();
        $this->useCentralQueue();

        $this->queueImport($this->acme, 'acme', "name,email\nAda,restored@acme.test\n");

        $this->leaveTenant();
        $this->assertFalse(tenancy()->initialized);

        $during = null;
        Event::listen(JobProcessing::class, function () use (&$during) {
            $during = tenancy()->initialized ? (string) tenant()->getTenantKey() : 'central';
        });

        $this->workQueue();

        $this->assertSame('acme', $during);
        $this->assertFalse(tenancy()->initialized);

        $this->acme->run(function () {
            $this->assertSame(['restored@acme.test'], Contact::query()->pluck('email')->all());
        });
        $this->globex->run(function () {
            $this->assertSame(0, Contact::query()->count());
        });
    }

    public function test_import_reports_are_not_reachable_across_tenants(): void
    {
        $this->tenants();

        $acmeId = $this->acme->run(function () {
            $admin = User::query()->where('email', 'ada@acme.test')->firstOrFail();

            return ContactImport::factory()->create([
                'user_id' => $admin->id,
                'original_filename' => 'acme-only.csv',
                'status' => ImportStatus::Completed,
                'stored_path' => null,
            ])->id;
        });

        $globexId = $this->globex->run(function () {
            $admin = User::query()->where('email', 'gus@globex.test')->firstOrFail();

            return ContactImport::factory()->create([
                'user_id' => $admin->id,
                'original_filename' => 'globex-only.csv',
                'status' => ImportStatus::Completed,
                'stored_path' => null,
            ])->id;
        });

        $onlyGlobexId = $this->globex->run(function () {
            $admin = User::query()->where('email', 'gus@globex.test')->firstOrFail();

            return ContactImport::factory()->create([
                'user_id' => $admin->id,
                'original_filename' => 'globex-extra.csv',
                'status' => ImportStatus::Completed,
                'stored_path' => null,
            ])->id;
        });

        $this->assertSame($acmeId, $globexId);

        $acme = $this->login('acme.platform.test', 'ada@acme.test');

        $this->replaySession($acme)
            ->get('http://acme.platform.test/admin/imports')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('imports.data', 1)
                ->where('imports.data.0.original_filename', 'acme-only.csv'));

        $this->replaySession($acme)
            ->get('http://acme.platform.test/admin/imports/'.$acmeId)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('contactImport.original_filename', 'acme-only.csv'));

        $this->replaySession($acme)
            ->get('http://acme.platform.test/admin/imports/'.$onlyGlobexId)
            ->assertNotFound();

        $this->replaySession($acme)
            ->get('http://globex.platform.test/admin/imports/'.$globexId)
            ->assertRedirect(route('tenant.login'));

        $globex = $this->login('globex.platform.test', 'gus@globex.test');

        $this->replaySession($globex)
            ->get('http://globex.platform.test/admin/imports/'.$globexId)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('contactImport.original_filename', 'globex-only.csv'));

        $this->replaySession($globex)
            ->get('http://globex.platform.test/admin/imports')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('imports.data', 2)
                ->where('imports.data', fn ($rows) => collect($rows)->pluck('original_filename')->sort()->values()->all() === ['globex-extra.csv', 'globex-only.csv']));
    }

    private function queueImport(Tenant $tenant, string $tenantId, string $csv): void
    {
        $tenant->run(function () use ($csv, $tenantId) {
            $owner = User::query()->firstOrFail();
            $relative = 'imports/'.$tenantId.'.csv';
            Storage::disk('local')->put($relative, $csv);
            $this->rememberImportFile(Storage::disk('local')->path($relative));

            $import = new ContactImport;
            $import->user_id = $owner->id;
            $import->original_filename = $tenantId.'.csv';
            $import->stored_path = $relative;
            $import->status = ImportStatus::Pending;
            $import->save();

            ImportContactsJob::dispatch($import->id);
        });
    }

    private function jobPayloads(): Collection
    {
        $this->leaveTenant();

        return DB::connection($this->centralConnection())->table('jobs')->orderBy('id')->pluck('payload');
    }
}
