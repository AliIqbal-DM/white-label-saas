<?php

namespace Tests\Tenancy;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ContactSchemaTest extends TenantTestCase
{
    public function test_contacts_belong_to_an_owner_and_repeat_a_null_email(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        $tenant->run(function () {
            $this->assertTrue(Schema::hasTable('contacts'));

            $name = $this->column('contacts', 'name');
            $email = $this->column('contacts', 'email');
            $phone = $this->column('contacts', 'phone');
            $company = $this->column('contacts', 'company');
            $shared = $this->column('contacts', 'is_shared');

            $this->assertSame('varchar', $name->data_type);
            $this->assertSame(120, (int) $name->length);
            $this->assertSame('NO', $name->nullable);

            $this->assertSame('varchar', $email->data_type);
            $this->assertSame(255, (int) $email->length);
            $this->assertSame('YES', $email->nullable);

            $this->assertSame('varchar', $phone->data_type);
            $this->assertSame(30, (int) $phone->length);
            $this->assertSame('YES', $phone->nullable);

            $this->assertSame('varchar', $company->data_type);
            $this->assertSame(120, (int) $company->length);
            $this->assertSame('YES', $company->nullable);

            $this->assertSame('tinyint', $shared->data_type);
            $this->assertSame('NO', $shared->nullable);
            $this->assertSame('0', (string) $shared->default_value);

            $this->assertSame(['owner_id'], $this->indexedColumns('contacts', unique: false, exact: ['owner_id']));
            $this->assertSame(['name'], $this->indexedColumns('contacts', unique: false, exact: ['name']));
            $this->assertSame(['email'], $this->indexedColumns('contacts', unique: false, exact: ['email']));
            $this->assertSame(
                ['owner_id', 'email'],
                $this->indexedColumns('contacts', unique: true, exact: ['owner_id', 'email']),
            );
            $this->assertSame('RESTRICT', $this->deleteRule('contacts', 'owner_id'));

            $owner = User::query()->firstOrFail();
            $other = User::factory()->create();

            $this->insertContact($owner, 'Ada', null);
            $this->insertContact($owner, 'Bea', null);
            $this->insertContact($owner, 'Cam', 'ada@acme.test');

            $this->assertSame(2, DB::table('contacts')->where('owner_id', $owner->id)->whereNull('email')->count());

            try {
                $this->insertContact($owner, 'Ada Again', 'ada@acme.test');
                $this->fail('The same email was stored twice for one owner.');
            } catch (UniqueConstraintViolationException) {
                $this->addToAssertionCount(1);
            }

            $this->insertContact($other, 'Ada', 'ada@acme.test');

            $this->assertSame(
                1,
                DB::table('contacts')->where('owner_id', $other->id)->where('email', 'ada@acme.test')->count(),
            );

            try {
                $owner->delete();
                $this->fail('A user who still owns a contact was deleted.');
            } catch (QueryException) {
                $this->assertNotNull(User::query()->find($owner->id));
            }
        });
    }

    public function test_tags_are_unique_ignoring_case_and_follow_the_contact(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        $tenant->run(function () {
            $this->assertTrue(Schema::hasTable('tags'));
            $this->assertTrue(Schema::hasTable('contact_tag'));

            $name = $this->column('tags', 'name');
            $this->assertSame('varchar', $name->data_type);
            $this->assertSame(30, (int) $name->length);
            $this->assertSame('NO', $name->nullable);
            $this->assertStringContainsString('utf8mb4_unicode_ci', (string) $name->collation);

            $this->assertNotNull($this->indexNamed('tags', 'name', unique: true));
            $this->assertSame(
                ['contact_id', 'tag_id'],
                $this->indexedColumns('contact_tag', unique: true, exact: ['contact_id', 'tag_id']),
            );
            $this->assertSame('CASCADE', $this->deleteRule('contact_tag', 'contact_id'));
            $this->assertSame('CASCADE', $this->deleteRule('contact_tag', 'tag_id'));

            $tagId = DB::table('tags')->insertGetId(['name' => 'Vip']);

            try {
                DB::table('tags')->insert(['name' => 'vip']);
                $this->fail('A tag name was stored twice with different case.');
            } catch (UniqueConstraintViolationException) {
                $this->addToAssertionCount(1);
            }

            $owner = User::query()->firstOrFail();
            $contactId = $this->insertContact($owner, 'Ada', 'ada@acme.test');
            DB::table('contact_tag')->insert([
                'contact_id' => $contactId,
                'tag_id' => $tagId,
            ]);

            DB::table('contacts')->where('id', $contactId)->delete();

            $this->assertSame(0, DB::table('contact_tag')->count());
            $this->assertSame(1, DB::table('tags')->count());
        });
    }

    public function test_notes_and_imports_keep_their_text_when_the_user_goes(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        $tenant->run(function () {
            $this->assertTrue(Schema::hasTable('notes'));
            $this->assertTrue(Schema::hasTable('contact_imports'));
            $this->assertTrue(Schema::hasTable('contact_import_skips'));

            $body = $this->column('notes', 'body');
            $this->assertSame('text', $body->data_type);
            $this->assertSame('NO', $body->nullable);
            $this->assertSame('CASCADE', $this->deleteRule('notes', 'contact_id'));
            $this->assertSame('SET NULL', $this->deleteRule('notes', 'user_id'));

            $status = $this->column('contact_imports', 'status');
            $this->assertSame('varchar', $status->data_type);
            $this->assertSame('pending', $status->default_value);
            $this->assertSame('0', (string) $this->column('contact_imports', 'total_rows')->default_value);
            $this->assertSame('0', (string) $this->column('contact_imports', 'imported_count')->default_value);
            $this->assertSame('0', (string) $this->column('contact_imports', 'skipped_count')->default_value);
            $this->assertSame('YES', $this->column('contact_imports', 'error_message')->nullable);
            $this->assertSame('YES', $this->column('contact_imports', 'stored_path')->nullable);
            $this->assertSame('YES', $this->column('contact_imports', 'started_at')->nullable);
            $this->assertSame('YES', $this->column('contact_imports', 'finished_at')->nullable);
            $this->assertSame('SET NULL', $this->deleteRule('contact_imports', 'user_id'));

            $this->assertSame('CASCADE', $this->deleteRule('contact_import_skips', 'contact_import_id'));
            $this->assertNotNull($this->indexNamed('contact_import_skips', 'contact_import_id'));
            $this->assertSame('json', $this->column('contact_import_skips', 'values')->data_type);

            $owner = User::query()->firstOrFail();
            $author = User::factory()->create();
            $contactId = $this->insertContact($owner, 'Ada', 'ada@acme.test');
            $noteId = DB::table('notes')->insertGetId([
                'contact_id' => $contactId,
                'user_id' => $author->id,
                'body' => 'Called on Monday.',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $importId = DB::table('contact_imports')->insertGetId([
                'user_id' => $author->id,
                'original_filename' => 'people.csv',
                'stored_path' => 'imports/people.csv',
                'status' => 'pending',
                'total_rows' => 0,
                'imported_count' => 0,
                'skipped_count' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $skipId = DB::table('contact_import_skips')->insertGetId([
                'contact_import_id' => $importId,
                'row_number' => 2,
                'reason' => 'Missing name',
                'values' => json_encode(['name' => '']),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $author->delete();

            $note = DB::table('notes')->where('id', $noteId)->first();
            $this->assertSame('Called on Monday.', $note->body);
            $this->assertNull($note->user_id);
            $this->assertNull(DB::table('contact_imports')->where('id', $importId)->value('user_id'));

            DB::table('contacts')->where('id', $contactId)->delete();
            $this->assertSame(0, DB::table('notes')->count());

            DB::table('contact_imports')->where('id', $importId)->delete();
            $this->assertNull(DB::table('contact_import_skips')->where('id', $skipId)->first());
        });
    }

    private function insertContact(User $owner, string $name, ?string $email): int
    {
        return DB::table('contacts')->insertGetId([
            'owner_id' => $owner->id,
            'name' => $name,
            'email' => $email,
            'is_shared' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function column(string $table, string $name): object
    {
        $column = DB::selectOne(
            'select DATA_TYPE as data_type, CHARACTER_MAXIMUM_LENGTH as length,
                    IS_NULLABLE as nullable, COLUMN_DEFAULT as default_value,
                    COLLATION_NAME as collation
             from information_schema.COLUMNS
             where TABLE_SCHEMA = database()
               and TABLE_NAME = ?
               and COLUMN_NAME = ?',
            [$table, $name],
        );

        $this->assertNotNull($column, "Missing column {$table}.{$name}.");

        return $column;
    }

    private function deleteRule(string $table, string $column): string
    {
        $rule = DB::selectOne(
            'select rc.DELETE_RULE as delete_rule
             from information_schema.KEY_COLUMN_USAGE k
             join information_schema.REFERENTIAL_CONSTRAINTS rc
               on rc.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA
              and rc.CONSTRAINT_NAME = k.CONSTRAINT_NAME
             where k.TABLE_SCHEMA = database()
               and k.TABLE_NAME = ?
               and k.COLUMN_NAME = ?
               and k.REFERENCED_TABLE_NAME is not null',
            [$table, $column],
        );

        $this->assertNotNull($rule, "Missing foreign key {$table}.{$column}.");

        return $rule->delete_rule;
    }

    /**
     * @param  list<string>|null  $exact
     * @return list<string>|null
     */
    private function indexedColumns(string $table, bool $unique, ?array $exact = null): ?array
    {
        $groups = [];

        foreach ($this->statistics($table) as $row) {
            if (((int) $row->non_unique === 0) !== $unique) {
                continue;
            }

            $groups[$row->index_name][(int) $row->seq] = $row->column_name;
        }

        foreach ($groups as $columns) {
            ksort($columns);
            $columns = array_values($columns);

            if ($exact === null || $columns === $exact) {
                return $columns;
            }
        }

        return null;
    }

    private function indexNamed(string $table, string $column, bool $unique = false): ?string
    {
        foreach ($this->statistics($table) as $row) {
            if ($row->column_name !== $column) {
                continue;
            }

            if ($unique && (int) $row->non_unique !== 0) {
                continue;
            }

            return $row->index_name;
        }

        return null;
    }

    /**
     * @return list<object>
     */
    private function statistics(string $table): array
    {
        return DB::select(
            'select INDEX_NAME as index_name, COLUMN_NAME as column_name,
                    NON_UNIQUE as non_unique, SEQ_IN_INDEX as seq
             from information_schema.STATISTICS
             where TABLE_SCHEMA = database()
               and TABLE_NAME = ?
             order by INDEX_NAME, SEQ_IN_INDEX',
            [$table],
        );
    }
}
