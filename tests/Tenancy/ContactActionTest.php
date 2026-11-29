<?php

namespace Tests\Tenancy;

use App\Actions\Contacts\AddNote;
use App\Actions\Contacts\CreateContact;
use App\Actions\Contacts\DeleteContact;
use App\Actions\Contacts\DeleteNote;
use App\Actions\Contacts\SyncContactTags;
use App\Actions\Contacts\UpdateContact;
use App\Actions\Contacts\UpdateNote;
use App\Models\Contact;
use App\Models\Note;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ContactActionTest extends TenantTestCase
{
    public function test_creating_a_contact_assigns_the_acting_user_and_normalizes_fields(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        $tenant->run(function () {
            $owner = User::factory()->create();
            Tag::factory()->create(['name' => 'vip']);

            $contact = app(CreateContact::class)(
                $owner,
                '  Ada Lovelace  ',
                '  Ada@Acme.test  ',
                '  +1 (555) 010-1000  ',
                '  Acme  ',
                true,
                [' VIP ', 'vip', '', '  Client  ', 'client'],
            );

            $this->assertSame($owner->id, $contact->owner_id);
            $this->assertTrue($contact->owner->is($owner));
            $this->assertSame('Ada Lovelace', $contact->name);
            $this->assertSame('ada@acme.test', $contact->email);
            $this->assertSame('+1 (555) 010-1000', $contact->phone);
            $this->assertSame('Acme', $contact->company);
            $this->assertTrue($contact->is_shared);
            $this->assertEqualsCanonicalizing(['vip', 'Client'], $contact->tags()->pluck('name')->all());
            $this->assertSame(2, Tag::query()->count());

            $blank = app(CreateContact::class)($owner, 'Bea', '   ', '   ', '   ', false, []);

            $this->assertNull($blank->email);
            $this->assertNull($blank->phone);
            $this->assertNull($blank->company);
            $this->assertFalse($blank->is_shared);
        });
    }

    public function test_the_same_email_is_unique_per_owner(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        $tenant->run(function () {
            $owner = User::factory()->create();
            $other = User::factory()->create();

            app(CreateContact::class)($owner, 'Ada', 'ada@acme.test', null, null, false);
            app(CreateContact::class)($owner, 'No Mail', null, null, null, false);
            app(CreateContact::class)($owner, 'Also None', '  ', null, null, false);

            try {
                app(CreateContact::class)($owner, 'Ada Again', ' ADA@acme.test ', null, null, false);
                $this->fail('A duplicate email was accepted for the same owner.');
            } catch (ValidationException $exception) {
                $this->assertSame(
                    'This owner already has a contact with this email.',
                    $exception->errors()['email'][0],
                );
            }

            $theirs = app(CreateContact::class)($other, 'Ada', 'ada@acme.test', null, null, false);

            $this->assertSame('ada@acme.test', $theirs->email);
            $this->assertSame($other->id, $theirs->owner_id);
            $this->assertSame(2, Contact::query()->where('owner_id', $owner->id)->whereNull('email')->count());
        });
    }

    public function test_updating_a_contact_keeps_the_owner_and_its_own_email(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        $tenant->run(function () {
            $owner = User::factory()->create();
            $other = User::factory()->create();
            $contact = app(CreateContact::class)($owner, 'Ada', 'ada@acme.test', null, 'Acme', true, ['Vip']);
            app(CreateContact::class)($owner, 'Bea', 'bea@acme.test', null, null, false);

            $updated = app(UpdateContact::class)(
                $contact,
                'Ada Lovelace',
                ' ADA@acme.test ',
                '+44 20 7946 0991',
                '   ',
                false,
                [],
            );

            $this->assertSame($owner->id, $updated->refresh()->owner_id);
            $this->assertTrue($updated->owner->is($owner));
            $this->assertSame('Ada Lovelace', $updated->name);
            $this->assertSame('ada@acme.test', $updated->email);
            $this->assertSame('+44 20 7946 0991', $updated->phone);
            $this->assertNull($updated->company);
            $this->assertFalse($updated->is_shared);
            $this->assertSame(0, $updated->tags()->count());

            $updated->update(['owner_id' => $other->id]);
            $this->assertSame($owner->id, $updated->refresh()->owner_id);

            try {
                app(UpdateContact::class)($contact, 'Ada', 'bea@acme.test', null, null, false, []);
                $this->fail('Another contact\'s email was accepted for the same owner.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('email', $exception->errors());
            }

            $this->assertSame('ada@acme.test', $contact->refresh()->email);
        });
    }

    public function test_tag_sync_finds_or_creates_tags_and_enforces_the_limit(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        $tenant->run(function () {
            $contact = Contact::factory()->create();
            Tag::factory()->create(['name' => 'vip']);

            app(SyncContactTags::class)($contact, ['  VIP ', 'vip', '', '  Client ']);

            $this->assertEqualsCanonicalizing(['vip', 'Client'], $contact->tags()->pluck('name')->all());
            $this->assertSame(2, Tag::query()->count());

            app(SyncContactTags::class)($contact, ['Client']);

            $this->assertSame(['Client'], $contact->tags()->pluck('name')->all());

            $names = [];
            for ($i = 0; $i < 10; $i++) {
                $names[] = 'tag-'.$i;
            }
            $names[] = 'TAG-0';
            $names[] = '   ';

            app(SyncContactTags::class)($contact, $names);

            $this->assertSame(10, $contact->tags()->count());

            try {
                $tooMany = [];
                for ($i = 0; $i < 11; $i++) {
                    $tooMany[] = 'many-'.$i;
                }
                app(SyncContactTags::class)($contact, $tooMany);
                $this->fail('Eleven tags were accepted.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('tags', $exception->errors());
            }

            $this->assertSame(10, $contact->tags()->count());

            $tooLong = str_repeat('a', 31);

            try {
                app(SyncContactTags::class)($contact, [$tooLong]);
                $this->fail('A tag longer than 30 characters was accepted.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('tags', $exception->errors());
            }

            $this->assertSame(0, Tag::query()->where('name', $tooLong)->count());
            $this->assertSame(10, $contact->tags()->count());

            $exact = str_repeat('b', 30);
            app(SyncContactTags::class)($contact, [$exact]);

            $this->assertSame([$exact], $contact->tags()->pluck('name')->all());
        });
    }

    public function test_deleting_a_contact_removes_its_notes_and_keeps_the_tag(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        $tenant->run(function () {
            $owner = User::factory()->create();
            $contact = app(CreateContact::class)($owner, 'Ada', null, null, null, false, ['Vip']);
            $note = app(AddNote::class)($owner, $contact, 'Called on Monday.');

            app(DeleteContact::class)($contact);

            $this->assertNull(Contact::query()->find($contact->id));
            $this->assertNull(Note::query()->find($note->id));
            $this->assertNotNull(Tag::query()->where('name', 'Vip')->first());
            $this->assertSame(0, DB::table('contact_tag')->count());
        });
    }

    public function test_notes_record_the_author_and_keep_that_author_when_edited(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        $tenant->run(function () {
            $author = User::factory()->create();
            $contact = Contact::factory()->create();

            $note = app(AddNote::class)($author, $contact, '  Called on Monday.  ');

            $this->assertSame('Called on Monday.', $note->body);
            $this->assertSame($author->id, $note->user_id);
            $this->assertTrue($note->author->is($author));

            $updated = app(UpdateNote::class)($note, 'Called on Tuesday.');

            $this->assertSame('Called on Tuesday.', $updated->body);
            $this->assertSame($author->id, $updated->refresh()->user_id);

            try {
                app(AddNote::class)($author, $contact, '   ');
                $this->fail('An empty note was accepted.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('body', $exception->errors());
            }

            app(DeleteNote::class)($note);

            $this->assertNull(Note::query()->find($note->id));
            $this->assertNotNull(Contact::query()->find($contact->id));
        });
    }
}
