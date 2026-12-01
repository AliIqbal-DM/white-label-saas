<?php

namespace Tests\Tenancy;

use App\Enums\ImportStatus;
use App\Jobs\ImportContactsJob;
use App\Models\ContactImport;
use App\Models\ContactImportSkip;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

class ContactImportHttpTest extends TenantTestCase
{
    use RemovesTenantImportFiles;

    public function test_a_csv_or_txt_file_is_stored_and_queued(): void
    {
        $this->trackTenantStorage('acme');
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'name' => 'Ada',
            'email' => 'ada@acme.test',
        ]);

        $tenant->run(function () {
            User::factory()->create([
                'name' => 'Bea',
                'email' => 'bea@acme.test',
                'password' => 'password',
            ]);
        });

        Queue::fake();

        $this->login('acme.platform.test', 'ada@acme.test');

        $this->get('http://acme.platform.test/admin/imports/create')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Tenant/Imports/Create'));

        $csv = $this->post('http://acme.platform.test/admin/imports', [
            'file' => UploadedFile::fake()->createWithContent(
                'contacts.csv',
                "\xEF\xBB\xBFname,email\nAda,ada@acme.test\n",
            ),
        ]);

        $csvId = $tenant->run(function () {
            $import = ContactImport::query()->firstOrFail();
            $this->assertSame('contacts.csv', $import->original_filename);
            $this->assertSame(ImportStatus::Pending, $import->status);
            $this->assertMatchesRegularExpression('#^imports/[A-Za-z0-9]{40}\.csv$#', (string) $import->stored_path);
            $this->assertTrue(Storage::disk('local')->exists($import->stored_path));
            $absolute = Storage::disk('local')->path($import->stored_path);
            $this->assertStringContainsString('tenantacme', $absolute);
            $this->assertStringStartsWith('name,email', Storage::disk('local')->get($import->stored_path));
            $this->rememberImportFile($absolute);

            return $import->id;
        });

        $csv->assertRedirect('http://acme.platform.test/admin/imports/'.$csvId);
        Queue::assertPushed(ImportContactsJob::class, fn (ImportContactsJob $job) => $job->importId === $csvId);

        $this->get('http://acme.platform.test/admin/imports/'.$csvId)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tenant/Imports/Show')
                ->where('contactImport.status', 'pending')
                ->where('contactImport.running', true)
                ->where('contactImport.original_filename', 'contacts.csv')
                ->where('contactImport.user', 'Ada'));

        $this->login('acme.platform.test', 'bea@acme.test');

        $txt = $this->post('http://acme.platform.test/app/imports', [
            'file' => UploadedFile::fake()->createWithContent(
                'people.txt',
                "name,email\nBea,bea@acme.test\n",
            ),
        ]);

        $txtId = $tenant->run(function () {
            $import = ContactImport::query()->where('original_filename', 'people.txt')->firstOrFail();
            $this->rememberImportFile(Storage::disk('local')->path($import->stored_path));

            return $import->id;
        });

        $txt->assertRedirect('http://acme.platform.test/app/imports/'.$txtId);
        Queue::assertPushed(ImportContactsJob::class, 2);
    }

    public function test_a_file_without_a_name_column_is_rejected_and_nothing_is_queued(): void
    {
        $this->trackTenantStorage('acme');
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'email' => 'ada@acme.test',
        ]);

        Queue::fake();
        $this->login('acme.platform.test', 'ada@acme.test');

        $this->from('http://acme.platform.test/admin/imports/create')
            ->post('http://acme.platform.test/admin/imports', [
                'file' => UploadedFile::fake()->createWithContent(
                    'people.csv',
                    "email,phone\nada@acme.test,12345\n",
                ),
            ])
            ->assertRedirect('http://acme.platform.test/admin/imports/create')
            ->assertSessionHasErrors([
                'file' => 'The CSV must have a name column in the header row.',
            ]);

        Queue::assertNothingPushed();

        $tenant->run(function () {
            $this->assertSame(0, ContactImport::query()->count());
        });
    }

    public function test_a_binary_file_is_rejected(): void
    {
        $this->trackTenantStorage('acme');
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'email' => 'ada@acme.test',
        ]);

        Queue::fake();
        $this->login('acme.platform.test', 'ada@acme.test');

        $this->from('http://acme.platform.test/admin/imports/create')
            ->post('http://acme.platform.test/admin/imports', [
                'file' => UploadedFile::fake()->createWithContent(
                    'contacts.csv',
                    "name,email\nAda,ada@acme.test\0\n",
                ),
            ])
            ->assertRedirect('http://acme.platform.test/admin/imports/create')
            ->assertSessionHasErrors([
                'file' => 'The file must be UTF-8 text.',
            ]);

        Queue::assertNothingPushed();

        $tenant->run(function () {
            $this->assertSame(0, ContactImport::query()->count());
        });
    }

    public function test_an_oversized_file_is_rejected(): void
    {
        $this->trackTenantStorage('acme');
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'email' => 'ada@acme.test',
        ]);

        Queue::fake();
        $this->login('acme.platform.test', 'ada@acme.test');

        $this->from('http://acme.platform.test/admin/imports/create')
            ->post('http://acme.platform.test/admin/imports', [
                'file' => UploadedFile::fake()->create('contacts.csv', 5121),
            ])
            ->assertRedirect('http://acme.platform.test/admin/imports/create')
            ->assertSessionHasErrors([
                'file' => 'The file must be 5 MB or smaller.',
            ]);

        $this->from('http://acme.platform.test/admin/imports/create')
            ->post('http://acme.platform.test/admin/imports', [
                'file' => UploadedFile::fake()->createWithContent('people.pdf', "name\nAda\n"),
            ])
            ->assertSessionHasErrors([
                'file' => 'The file must be a .csv or .txt file.',
            ]);

        Queue::assertNothingPushed();

        $tenant->run(function () {
            $this->assertSame(0, ContactImport::query()->count());
        });
    }

    public function test_more_than_10000_data_rows_is_rejected(): void
    {
        $this->trackTenantStorage('acme');
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'email' => 'ada@acme.test',
        ]);

        Queue::fake();
        $this->login('acme.platform.test', 'ada@acme.test');

        $tooMany = "name,email\n";

        for ($i = 1; $i <= 10001; $i++) {
            $tooMany .= "Person {$i},p{$i}@acme.test\n";
        }

        $this->from('http://acme.platform.test/admin/imports/create')
            ->post('http://acme.platform.test/admin/imports', [
                'file' => UploadedFile::fake()->createWithContent('contacts.csv', $tooMany),
            ])
            ->assertRedirect('http://acme.platform.test/admin/imports/create')
            ->assertSessionHasErrors([
                'file' => 'A CSV import can include at most 10,000 contacts.',
            ]);

        Queue::assertNothingPushed();

        $underTheLimit = "name,email\n".str_repeat("\n", 10000)."Ada,ada@acme.test\n";

        $this->post('http://acme.platform.test/admin/imports', [
            'file' => UploadedFile::fake()->createWithContent('blanks.csv', $underTheLimit),
        ])->assertRedirect();

        Queue::assertPushed(ImportContactsJob::class, 1);

        $tenant->run(function () {
            $this->assertSame(1, ContactImport::query()->count());
            $import = ContactImport::query()->firstOrFail();
            $this->rememberImportFile(Storage::disk('local')->path($import->stored_path));
        });
    }

    public function test_a_second_import_is_refused_while_one_is_active(): void
    {
        $this->trackTenantStorage('acme');
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'email' => 'ada@acme.test',
        ]);

        $tenant->run(function () {
            User::factory()->create([
                'email' => 'bea@acme.test',
                'password' => 'password',
            ]);
            $ada = User::query()->where('email', 'ada@acme.test')->firstOrFail();
            ContactImport::factory()->create([
                'user_id' => $ada->id,
                'status' => ImportStatus::Pending,
            ]);
        });

        Queue::fake();
        $this->login('acme.platform.test', 'bea@acme.test');

        $this->post('http://acme.platform.test/app/imports', [
            'file' => UploadedFile::fake()->createWithContent('bea.csv', "name\nBea\n"),
        ])->assertRedirect();

        Queue::assertPushed(ImportContactsJob::class, 1);

        $this->login('acme.platform.test', 'ada@acme.test');

        foreach ([ImportStatus::Pending, ImportStatus::Processing] as $status) {
            $tenant->run(function () use ($status) {
                ContactImport::query()->where('original_filename', 'contacts.csv')->update([
                    'status' => $status->value,
                ]);
            });

            Queue::fake();

            $this->from('http://acme.platform.test/admin/imports/create')
                ->post('http://acme.platform.test/admin/imports', [
                    'file' => UploadedFile::fake()->createWithContent('again.csv', "name\nAda\n"),
                ])
                ->assertRedirect('http://acme.platform.test/admin/imports/create')
                ->assertSessionHasErrors([
                    'file' => 'You already have an import in progress. Wait for it to finish before starting another.',
                ]);

            Queue::assertNothingPushed();
        }

        $tenant->run(function () {
            ContactImport::query()->update(['status' => ImportStatus::Completed->value]);
            $this->assertSame(2, ContactImport::query()->count());

            foreach (ContactImport::query()->whereNotNull('stored_path')->get() as $import) {
                $this->rememberImportFile(Storage::disk('local')->path($import->stored_path));
            }
        });

        $this->post('http://acme.platform.test/admin/imports', [
            'file' => UploadedFile::fake()->createWithContent('later.csv', "name\nAda\n"),
        ])->assertRedirect();

        Queue::assertPushed(ImportContactsJob::class, 1);

        $tenant->run(function () {
            $import = ContactImport::query()->where('original_filename', 'later.csv')->firstOrFail();
            $this->rememberImportFile(Storage::disk('local')->path($import->stored_path));
        });
    }

    public function test_a_user_cannot_see_another_users_import_and_an_admin_can(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'name' => 'Ada',
            'email' => 'ada@acme.test',
        ]);

        $beaImportId = $tenant->run(function () {
            $bea = User::factory()->create([
                'name' => 'Bea',
                'email' => 'bea@acme.test',
                'password' => 'password',
            ]);
            User::factory()->create([
                'name' => 'Cam',
                'email' => 'cam@acme.test',
                'password' => 'password',
            ]);

            $beaImport = ContactImport::factory()->create([
                'user_id' => $bea->id,
                'original_filename' => 'bea.csv',
                'status' => ImportStatus::Completed,
                'total_rows' => 4,
                'imported_count' => 1,
                'skipped_count' => 3,
            ]);

            $skip = new ContactImportSkip;
            $skip->contact_import_id = $beaImport->id;
            $skip->row_number = 4;
            $skip->reason = 'The name field is required.';
            $skip->values = ['name' => '', 'email' => 'nope'];
            $skip->save();

            $ada = User::query()->where('email', 'ada@acme.test')->firstOrFail();
            ContactImport::factory()->create([
                'user_id' => $ada->id,
                'original_filename' => 'ada.csv',
                'status' => ImportStatus::Pending,
            ]);

            return $beaImport->id;
        });

        $this->login('acme.platform.test', 'cam@acme.test');

        $this->get('http://acme.platform.test/app/imports')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tenant/Imports/Index')
                ->has('imports.data', 0));

        $this->get('http://acme.platform.test/app/imports/'.$beaImportId)->assertForbidden();

        $this->login('acme.platform.test', 'bea@acme.test');

        $this->get('http://acme.platform.test/app/imports')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tenant/Imports/Index')
                ->has('imports.data', 1)
                ->where('imports.data.0.original_filename', 'bea.csv')
                ->where('imports.data.0.user', 'Bea'));

        $this->get('http://acme.platform.test/app/imports/'.$beaImportId)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tenant/Imports/Show')
                ->where('contactImport.user', 'Bea')
                ->where('contactImport.skipped_count', 3)
                ->where('contactImport.unlisted_skips', 2)
                ->where('contactImport.skips.0.row_number', 4)
                ->where('contactImport.skips.0.reason', 'The name field is required.')
                ->where('contactImport.skips.0.values.email', 'nope')
                ->where('contactImport.running', false));

        $this->login('acme.platform.test', 'ada@acme.test');

        $this->get('http://acme.platform.test/admin/imports')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('imports.data', 2)
                ->where('imports.data.0.original_filename', 'ada.csv')
                ->where('imports.data.1.original_filename', 'bea.csv'));

        $this->get('http://acme.platform.test/admin/imports/'.$beaImportId)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('contactImport.original_filename', 'bea.csv'));
    }

    public function test_the_sample_csv_has_a_header_and_two_rows(): void
    {
        $this->createTenant('acme', 'acme.platform.test', [
            'email' => 'ada@acme.test',
        ]);

        $this->login('acme.platform.test', 'ada@acme.test');

        $response = $this->get('http://acme.platform.test/admin/imports/sample');
        $response->assertOk();
        $response->assertHeader('content-disposition');

        $csv = $response->streamedContent();
        $this->assertStringContainsString('name,email,phone,company,tags', $csv);
        $this->assertStringContainsString('Ada Lovelace', $csv);
        $this->assertStringContainsString('Grace Hopper', $csv);
        $this->assertSame(3, substr_count($csv, "\n"));
    }

    private function login(string $domain, string $email, string $password = 'password'): void
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        $this->post('http://'.$domain.'/login', [
            'email' => $email,
            'password' => $password,
        ])->assertRedirect($this->tenantAreaHome($domain, $email));
    }
}
