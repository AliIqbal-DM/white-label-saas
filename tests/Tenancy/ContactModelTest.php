<?php

namespace Tests\Tenancy;

use App\Enums\ImportStatus;
use App\Models\Contact;
use App\Models\ContactImport;
use App\Models\ContactImportSkip;
use App\Models\Note;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Support\Carbon;

class ContactModelTest extends TenantTestCase
{
    public function test_contacts_tags_notes_and_imports_relate_and_cast(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        $tenant->run(function () {
            $owner = User::factory()->create();
            $contact = Contact::factory()->create([
                'owner_id' => $owner->id,
                'is_shared' => 1,
            ]);
            $tag = Tag::factory()->create(['name' => 'Vip']);
            $contact->tags()->attach($tag);
            $note = Note::factory()->create([
                'contact_id' => $contact->id,
                'user_id' => $owner->id,
                'body' => 'Called on Monday.',
            ]);
            $import = ContactImport::factory()->create([
                'user_id' => $owner->id,
                'status' => 'completed',
                'total_rows' => '4',
                'imported_count' => '3',
                'skipped_count' => '1',
                'started_at' => '2026-11-29 10:00:00',
                'finished_at' => '2026-11-29 10:05:00',
            ]);
            $skip = new ContactImportSkip;
            $skip->contact_import_id = $import->id;
            $skip->row_number = 2;
            $skip->reason = 'Missing name';
            $skip->values = ['email' => 'not-an-email'];
            $skip->save();

            $this->assertTrue($owner->contacts()->first()->is($contact));
            $this->assertTrue($contact->owner->is($owner));
            $this->assertTrue($contact->tags()->first()->is($tag));
            $this->assertTrue($tag->contacts()->first()->is($contact));
            $this->assertTrue($contact->notes()->first()->is($note));
            $this->assertTrue($note->contact->is($contact));
            $this->assertTrue($note->author->is($owner));
            $this->assertFalse($tag->usesTimestamps());

            $this->assertTrue($contact->refresh()->is_shared);
            $this->assertIsBool($contact->is_shared);

            $import->refresh();
            $this->assertSame(ImportStatus::Completed, $import->status);
            $this->assertSame(4, $import->total_rows);
            $this->assertSame(3, $import->imported_count);
            $this->assertSame(1, $import->skipped_count);
            $this->assertInstanceOf(Carbon::class, $import->started_at);
            $this->assertInstanceOf(Carbon::class, $import->finished_at);
            $this->assertTrue($import->user->is($owner));
            $this->assertTrue($import->skips()->first()->is($skip));
            $this->assertSame(['email' => 'not-an-email'], $skip->refresh()->values);
            $this->assertTrue($skip->contactImport->is($import));
        });
    }

    public function test_the_owner_cannot_be_mass_assigned(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        $tenant->run(function () {
            $owner = User::factory()->create();
            $other = User::factory()->create();
            $contact = Contact::factory()->create([
                'owner_id' => $owner->id,
                'name' => 'Ada',
            ]);

            $contact->update([
                'owner_id' => $other->id,
                'name' => 'Changed',
            ]);

            $contact->refresh();
            $this->assertSame('Changed', $contact->name);
            $this->assertSame($owner->id, $contact->owner_id);
            $this->assertTrue($contact->owner->is($owner));
        });
    }
}
