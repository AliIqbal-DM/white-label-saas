<?php

namespace Tests\Tenancy;

use App\Actions\Contacts\AddNote;
use App\Actions\Contacts\CreateContact;
use App\Actions\Contacts\UpdateNote;
use App\Actions\Users\DeleteUser;
use App\Exceptions\ContactReassignmentException;
use App\Models\Contact;
use App\Models\ContactImport;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;

class DeleteUserContactsTest extends TenantTestCase
{
    public function test_deleting_a_user_reassigns_their_contacts_and_keeps_their_notes(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        $tenant->run(function () {
            $admin = User::query()->firstOrFail();
            $member = User::factory()->create();
            app(CreateContact::class)($admin, 'Admin blank', null, null, null, false);
            $contact = app(CreateContact::class)(
                $member,
                'Ada',
                'ada@acme.test',
                null,
                'Acme',
                false,
                ['Vip'],
            );
            $blank = app(CreateContact::class)($member, 'No mail', null, null, null, false);
            $note = app(AddNote::class)($member, $contact, 'Called on Monday.');
            $import = ContactImport::factory()->create([
                'user_id' => $member->id,
                'original_filename' => 'people.csv',
            ]);

            app(DeleteUser::class)($member, $admin);

            $this->assertNull(User::query()->find($member->id));

            $contact->refresh();
            $this->assertSame($admin->id, $contact->owner_id);
            $this->assertSame('Ada', $contact->name);
            $this->assertSame('ada@acme.test', $contact->email);
            $this->assertSame('Vip', $contact->tags()->value('name'));

            $this->assertSame($admin->id, $blank->refresh()->owner_id);
            $this->assertNull($blank->email);

            $note->refresh();
            $this->assertSame('Called on Monday.', $note->body);
            $this->assertNull($note->user_id);
            $this->assertNull($note->author);
            $this->assertNull($import->refresh()->user_id);
        });
    }

    public function test_a_note_still_works_after_its_author_is_deleted(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        $tenant->run(function () {
            $admin = User::query()->firstOrFail();
            $owner = User::factory()->create();
            $author = User::factory()->create();
            $contact = app(CreateContact::class)($owner, 'Ada', null, null, null, true);
            $note = app(AddNote::class)($author, $contact, 'Called on Monday.');

            app(DeleteUser::class)($author, $admin);

            $this->assertSame($owner->id, $contact->refresh()->owner_id);
            $this->assertNotNull(User::query()->find($owner->id));

            $note->refresh();
            $this->assertSame('Called on Monday.', $note->body);
            $this->assertNull($note->user_id);
            $this->assertNull($note->author);
            $this->assertTrue($contact->notes()->first()->is($note));

            $updated = app(UpdateNote::class)($note, 'Called on Tuesday.');

            $this->assertSame('Called on Tuesday.', $updated->body);
            $this->assertNull($updated->user_id);

            $this->assertTrue(Gate::forUser($admin)->allows('update', $note));
            $this->assertTrue(Gate::forUser($admin)->allows('delete', $note));
            $this->assertFalse(Gate::forUser($owner)->allows('update', $note));
            $this->assertFalse(Gate::forUser($owner)->allows('delete', $note));
        });
    }

    public function test_delete_stops_when_reassigning_would_duplicate_an_email(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        [$memberId, $contactId] = $tenant->run(function () {
            $admin = User::query()->firstOrFail();
            $member = User::factory()->create();
            app(CreateContact::class)($admin, 'Admin Ada', 'ada@acme.test', null, null, false);
            $theirs = app(CreateContact::class)($member, 'Member Ada', 'ada@acme.test', null, null, false);

            try {
                app(DeleteUser::class)($member, $admin);
                $this->fail('The user was deleted even though the email would be duplicated.');
            } catch (ContactReassignmentException $exception) {
                $this->assertSame(
                    'These contacts use an email you already have. Change one of the emails, then delete the user.',
                    $exception->getMessage(),
                );
            }

            $this->assertNotNull(User::query()->find($member->id));
            $this->assertSame($member->id, $theirs->refresh()->owner_id);

            return [$member->id, $theirs->id];
        });

        $this->post('http://acme.platform.test/login', [
            'email' => 'admin@example.com',
            'password' => 'password',
        ])->assertRedirect(route('tenant.admin.dashboard'));

        $this->followingRedirects()
            ->from('http://acme.platform.test/admin/users')
            ->delete('http://acme.platform.test/admin/users/'.$memberId)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tenant/Users/Index')
                ->where(
                    'flash.error',
                    'These contacts use an email you already have. Change one of the emails, then delete the user.',
                ));

        $tenant->run(function () use ($memberId, $contactId) {
            $member = User::query()->findOrFail($memberId);
            $contact = Contact::query()->findOrFail($contactId);
            $admin = User::query()->where('email', 'admin@example.com')->firstOrFail();

            $this->assertSame($member->id, $contact->owner_id);
            $this->assertSame('Member Ada', $contact->name);
            $this->assertSame('ada@acme.test', $contact->email);
            $this->assertTrue(
                Contact::query()->where('owner_id', $admin->id)->where('email', 'ada@acme.test')->exists(),
            );
        });
    }
}
