<?php

namespace Tests\Tenancy;

use App\Enums\ImportStatus;
use App\Jobs\ImportContactsJob;
use App\Models\Contact;
use App\Models\ContactImport;
use App\Models\ContactImportSkip;
use App\Models\Tag;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class ImportContactsJobTest extends TenantTestCase
{
    use RemovesTenantImportFiles;

    public function test_a_valid_file_imports_every_row(): void
    {
        $job = new ImportContactsJob(1);
        $this->assertSame(1, $job->tries);
        $this->assertSame(300, $job->timeout);
        $this->assertNotContains(SerializesModels::class, class_uses_recursive(ImportContactsJob::class));
        $this->assertContains(Dispatchable::class, class_uses_recursive(ImportContactsJob::class));

        $this->trackTenantStorage('acme');
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        $tenant->run(function () {
            $owner = User::query()->firstOrFail();
            $csv = "\xEF\xBB\xBFName,Email,Phone,Company,Tags,is_shared,notes\n"
                ."Ada Lovelace, Ada@Acme.test, +1 (555) 010-1000, Acme, vip; client,1,secret\n"
                ."José,jose@acme.test,555-010-1234,Navy,compiler,1,nope\n";

            $absolute = $this->import($owner, $csv);

            $this->assertFileDoesNotExist($absolute);
            $this->assertSame(2, Contact::query()->count());
            $this->assertSame(0, DB::table('notes')->count());

            $ada = Contact::query()->where('email', 'ada@acme.test')->firstOrFail();
            $this->assertSame($owner->id, $ada->owner_id);
            $this->assertSame('Ada Lovelace', $ada->name);
            $this->assertSame('+1 (555) 010-1000', $ada->phone);
            $this->assertSame('Acme', $ada->company);
            $this->assertFalse($ada->is_shared);
            $this->assertEqualsCanonicalizing(['vip', 'client'], $ada->tags()->pluck('name')->all());

            $jose = Contact::query()->where('email', 'jose@acme.test')->firstOrFail();
            $this->assertSame('José', $jose->name);
            $this->assertFalse($jose->is_shared);
            $this->assertSame(['compiler'], $jose->tags()->pluck('name')->all());

            $import = ContactImport::query()->firstOrFail();
            $this->assertSame(ImportStatus::Completed, $import->status);
            $this->assertSame(2, $import->total_rows);
            $this->assertSame(2, $import->imported_count);
            $this->assertSame(0, $import->skipped_count);
            $this->assertNotNull($import->started_at);
            $this->assertNotNull($import->finished_at);
        });
    }

    public function test_a_mixed_file_imports_good_rows_and_reports_each_bad_row(): void
    {
        $this->trackTenantStorage('acme');
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        $tenant->run(function () {
            $owner = User::query()->firstOrFail();
            $csv = "name,email,phone,company,tags\n"
                ."Ada,ada@acme.test,12345,Acme,vip\n"
                .",not-an-email,abcde,Acme,vip\n"
                ."Bob,bob@acme.test,12-34,Acme,vip\n";

            $this->import($owner, $csv);

            $this->assertSame(['Ada'], Contact::query()->orderBy('id')->pluck('name')->all());

            $import = ContactImport::query()->firstOrFail();
            $this->assertSame(3, $import->total_rows);
            $this->assertSame(1, $import->imported_count);
            $this->assertSame(2, $import->skipped_count);

            $skips = ContactImportSkip::query()->orderBy('row_number')->get();
            $this->assertCount(2, $skips);

            $this->assertSame(3, $skips[0]->row_number);
            $this->assertSame(
                'The name field is required. The email field must be a valid email address. The phone must contain at least 5 digits and may only use digits, spaces, and + - ( ) .',
                $skips[0]->reason,
            );
            $this->assertEquals([
                'name' => '',
                'email' => 'not-an-email',
                'phone' => 'abcde',
                'company' => 'Acme',
                'tags' => 'vip',
            ], $skips[0]->values);

            $this->assertSame(4, $skips[1]->row_number);
            $this->assertSame(
                'The phone must contain at least 5 digits and may only use digits, spaces, and + - ( ) .',
                $skips[1]->reason,
            );
            $this->assertSame('Bob', $skips[1]->values['name']);
            $this->assertSame('12-34', $skips[1]->values['phone']);
        });
    }

    public function test_duplicate_emails_are_skipped(): void
    {
        $this->trackTenantStorage('acme');
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        $tenant->run(function () {
            $owner = User::query()->firstOrFail();
            $other = User::factory()->create();
            Contact::factory()->create([
                'owner_id' => $owner->id,
                'email' => 'ada@acme.test',
            ]);
            Contact::factory()->create([
                'owner_id' => $other->id,
                'email' => 'bea@acme.test',
            ]);

            $csv = "name,email\n"
                ."Ada,Ada@Acme.test\n"
                ."Bea,Bea@Acme.test\n"
                ."Bea Again,bea@acme.test\n";

            $this->import($owner, $csv);

            $owned = Contact::query()->where('owner_id', $owner->id)->orderBy('id')->get();
            $this->assertSame(['ada@acme.test', 'bea@acme.test'], $owned->pluck('email')->all());
            $this->assertSame('Bea', $owned[1]->name);
            $this->assertFalse($owned[1]->is_shared);

            $skips = ContactImportSkip::query()->orderBy('row_number')->get();
            $this->assertSame([2, 4], $skips->pluck('row_number')->all());
            $this->assertSame(
                'This owner already has a contact with this email.',
                $skips[0]->reason,
            );
            $this->assertSame(
                'This owner already has a contact with this email.',
                $skips[1]->reason,
            );
        });
    }

    public function test_tags_are_created_once_and_reused(): void
    {
        $this->trackTenantStorage('acme');
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        $tenant->run(function () {
            $owner = User::query()->firstOrFail();
            Tag::factory()->create(['name' => 'VIP']);

            $csv = "name,email,tags\n"
                ."Ada,ada@acme.test,vip; Client\n"
                ."Bea,bea@acme.test,VIP; client\n";

            $this->import($owner, $csv);

            $this->assertSame(2, Tag::query()->count());
            $this->assertSame('VIP', Tag::query()->whereRaw('lower(name) = ?', ['vip'])->value('name'));
            $this->assertSame('Client', Tag::query()->whereRaw('lower(name) = ?', ['client'])->value('name'));

            $ada = Contact::query()->where('email', 'ada@acme.test')->firstOrFail()->tags()->pluck('tags.id')->sort()->values()->all();
            $bea = Contact::query()->where('email', 'bea@acme.test')->firstOrFail()->tags()->pluck('tags.id')->sort()->values()->all();
            $this->assertSame($ada, $bea);
            $this->assertCount(2, $ada);
        });
    }

    public function test_blank_lines_are_ignored(): void
    {
        $this->trackTenantStorage('acme');
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        $tenant->run(function () {
            $owner = User::query()->firstOrFail();
            $csv = "name,email\n"
                ."\n"
                ."Ada,ada@acme.test\n"
                ."\n"
                .",not-an-email\n";

            $this->import($owner, $csv);

            $import = ContactImport::query()->firstOrFail();
            $this->assertSame(2, $import->total_rows);
            $this->assertSame(1, $import->imported_count);
            $this->assertSame(1, $import->skipped_count);

            $skip = ContactImportSkip::query()->firstOrFail();
            $this->assertSame(5, $skip->row_number);
            $this->assertSame('The name field is required. The email field must be a valid email address.', $skip->reason);
        });
    }

    public function test_only_the_first_1000_skips_are_stored(): void
    {
        $this->trackTenantStorage('acme');
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        $tenant->run(function () {
            $owner = User::query()->firstOrFail();
            $csv = "name,email\n";

            for ($i = 1; $i <= 1001; $i++) {
                $csv .= ",p{$i}@acme.test\n";
            }

            $this->import($owner, $csv);

            $import = ContactImport::query()->firstOrFail();
            $this->assertSame(1001, $import->skipped_count);
            $this->assertSame(0, $import->imported_count);
            $this->assertSame(1000, ContactImportSkip::query()->count());
            $this->assertSame(2, ContactImportSkip::query()->min('row_number'));
            $this->assertSame(1001, ContactImportSkip::query()->max('row_number'));
        });
    }

    public function test_a_10000_row_file_finishes(): void
    {
        $this->trackTenantStorage('acme');
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        $tenant->run(function () {
            $owner = User::query()->firstOrFail();
            $csv = fopen('php://temp', 'w+');
            fwrite($csv, "name,email\n");

            for ($i = 1; $i <= 10000; $i++) {
                fwrite($csv, "Person {$i},p{$i}@acme.test\n");
            }

            rewind($csv);
            $absolute = $this->import($owner, stream_get_contents($csv));
            fclose($csv);

            $import = ContactImport::query()->firstOrFail();
            $this->assertSame(ImportStatus::Completed, $import->status);
            $this->assertSame(10000, $import->total_rows);
            $this->assertSame(10000, $import->imported_count);
            $this->assertSame(0, $import->skipped_count);
            $this->assertSame(10000, Contact::query()->count());
            $this->assertSame('Person 1', Contact::query()->orderBy('id')->value('name'));
            $this->assertSame('Person 10000', Contact::query()->orderByDesc('id')->value('name'));
            $this->assertFileDoesNotExist($absolute);
        });
    }

    public function test_an_exception_marks_the_import_failed(): void
    {
        $this->trackTenantStorage('acme');
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        $tenant->run(function () {
            $owner = User::query()->firstOrFail();
            $relative = 'imports/people.csv';
            Storage::disk('local')->put($relative, "name,email\nAda,ada@acme.test\n");
            $absolute = Storage::disk('local')->path($relative);
            $this->rememberImportFile($absolute);

            $import = new ContactImport;
            $import->user_id = null;
            $import->original_filename = 'people.csv';
            $import->stored_path = $relative;
            $import->status = ImportStatus::Pending;
            $import->save();

            $job = new ImportContactsJob($import->id);

            try {
                $job->handle();
                $this->fail('A missing importer should fail the import.');
            } catch (RuntimeException $exception) {
                $this->assertSame('The user who started this import no longer exists.', $exception->getMessage());
            }

            $import->refresh();
            $this->assertSame(ImportStatus::Failed, $import->status);
            $this->assertSame('The user who started this import no longer exists.', $import->error_message);
            $this->assertNotNull($import->started_at);
            $this->assertNotNull($import->finished_at);
            $this->assertFileDoesNotExist($absolute);
            $this->assertSame(0, Contact::query()->count());

            $import->status = ImportStatus::Processing;
            $import->error_message = null;
            $import->save();

            $job->failed(new RuntimeException(str_repeat('x', 250)."\nmore detail"));
            $import->refresh();
            $this->assertSame(ImportStatus::Failed, $import->status);
            $this->assertSame(str_repeat('x', 200), $import->error_message);
        });
    }

    public function test_an_acme_import_stays_in_acme_and_the_file_is_removed(): void
    {
        $this->trackTenantStorage('acme');
        $this->trackTenantStorage('globex');
        $this->useCentralQueue();

        $acme = $this->createTenant('acme', 'acme.platform.test');
        $globex = $this->createTenant('globex', 'globex.platform.test');

        $absolute = $acme->run(function () {
            $owner = User::query()->firstOrFail();
            $relative = 'imports/people.csv';
            Storage::disk('local')->put($relative, "name,email\nAda,ada@acme.test\n");
            $path = Storage::disk('local')->path($relative);
            $this->rememberImportFile($path);

            $import = new ContactImport;
            $import->user_id = $owner->id;
            $import->original_filename = 'people.csv';
            $import->stored_path = $relative;
            $import->status = ImportStatus::Pending;
            $import->save();

            ImportContactsJob::dispatch($import->id);

            return $path;
        });

        $this->assertFalse(tenancy()->initialized);
        $this->assertStringContainsString('tenantacme', $absolute);
        $this->assertFileExists($absolute);
        $this->assertSame(1, DB::table('jobs')->count());
        $this->assertStringContainsString('"tenant_id":"acme"', (string) DB::table('jobs')->value('payload'));

        $this->workImports();

        $this->assertFalse(tenancy()->initialized);
        $this->assertFileDoesNotExist($absolute);
        $this->assertSame(0, DB::table('jobs')->count());

        $acme->run(function () {
            $this->assertSame(['Ada'], Contact::query()->pluck('name')->all());
            $this->assertSame(ImportStatus::Completed, ContactImport::query()->firstOrFail()->status);
        });

        $globex->run(function () {
            $this->assertSame(0, Contact::query()->count());
            $this->assertSame(0, ContactImport::query()->count());
        });
    }

    public function test_jobs_from_two_tenants_do_not_leak_across_a_worker(): void
    {
        $this->trackTenantStorage('acme');
        $this->trackTenantStorage('globex');
        $this->useCentralQueue();

        $acme = $this->createTenant('acme', 'acme.platform.test');
        $globex = $this->createTenant('globex', 'globex.platform.test');

        $this->queueImport($acme, 'acme', "name,email\nAda,ada@acme.test\n");
        $this->queueImport($globex, 'globex', "name,email\nGrace,grace@globex.test\n");

        $this->assertFalse(tenancy()->initialized);

        $payloads = DB::table('jobs')->orderBy('id')->pluck('payload');
        $this->assertCount(2, $payloads);
        $this->assertStringContainsString('"tenant_id":"acme"', (string) $payloads[0]);
        $this->assertStringContainsString('"tenant_id":"globex"', (string) $payloads[1]);

        $this->workImports();

        $this->assertFalse(tenancy()->initialized);

        $acme->run(function () {
            $this->assertSame(['ada@acme.test'], Contact::query()->pluck('email')->all());
        });

        $globex->run(function () {
            $this->assertSame(['grace@globex.test'], Contact::query()->pluck('email')->all());
        });
    }

    private function import(User $owner, string $csv): string
    {
        $relative = 'imports/people.csv';
        Storage::disk('local')->put($relative, $csv);
        $absolute = Storage::disk('local')->path($relative);
        $this->rememberImportFile($absolute);

        $import = new ContactImport;
        $import->user_id = $owner->id;
        $import->original_filename = 'people.csv';
        $import->stored_path = $relative;
        $import->status = ImportStatus::Pending;
        $import->save();

        (new ImportContactsJob($import->id))->handle();

        return $absolute;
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

    private function useCentralQueue(): void
    {
        config([
            'queue.default' => 'database',
            'queue.connections.database.connection' => config('database.default'),
        ]);

        DB::table('jobs')->delete();
    }

    private function workImports(): void
    {
        $this->assertFalse(tenancy()->initialized);

        $this->artisan('queue:work', [
            'connection' => 'database',
            '--stop-when-empty' => true,
            '--tries' => 1,
        ])->assertExitCode(0);
    }
}
