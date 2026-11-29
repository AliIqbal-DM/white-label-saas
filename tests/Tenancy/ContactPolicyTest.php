<?php

namespace Tests\Tenancy;

use App\Models\Contact;
use App\Models\ContactImport;
use App\Models\Note;
use App\Models\User;
use App\Policies\ContactImportPolicy;
use App\Policies\ContactPolicy;
use App\Policies\NotePolicy;
use Illuminate\Support\Facades\Gate;

class ContactPolicyTest extends TenantTestCase
{
    public function test_laravel_resolves_the_contact_policies(): void
    {
        $this->assertInstanceOf(ContactPolicy::class, Gate::getPolicyFor(Contact::class));
        $this->assertInstanceOf(NotePolicy::class, Gate::getPolicyFor(Note::class));
        $this->assertInstanceOf(ContactImportPolicy::class, Gate::getPolicyFor(ContactImport::class));
    }

    public function test_contact_access_follows_the_admin_the_owner_and_sharing(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        $tenant->run(function () {
            $admin = User::query()->firstOrFail();
            $owner = User::factory()->create();
            $colleague = User::factory()->create();
            $private = Contact::factory()->create([
                'owner_id' => $owner->id,
                'is_shared' => false,
            ]);
            $shared = Contact::factory()->shared()->create([
                'owner_id' => $owner->id,
            ]);

            $adminGate = Gate::forUser($admin);
            $ownerGate = Gate::forUser($owner);
            $colleagueGate = Gate::forUser($colleague);

            foreach ([$adminGate, $ownerGate, $colleagueGate] as $gate) {
                $this->assertTrue($gate->allows('viewAny', Contact::class));
                $this->assertTrue($gate->allows('create', Contact::class));
            }

            foreach ([$private, $shared] as $contact) {
                $this->assertTrue($adminGate->allows('view', $contact));
                $this->assertTrue($adminGate->allows('update', $contact));
                $this->assertTrue($adminGate->allows('delete', $contact));
                $this->assertTrue($adminGate->allows('addNote', $contact));

                $this->assertTrue($ownerGate->allows('view', $contact));
                $this->assertTrue($ownerGate->allows('update', $contact));
                $this->assertTrue($ownerGate->allows('delete', $contact));
                $this->assertTrue($ownerGate->allows('addNote', $contact));
            }

            $this->assertFalse($colleagueGate->allows('view', $private));
            $this->assertFalse($colleagueGate->allows('update', $private));
            $this->assertFalse($colleagueGate->allows('delete', $private));
            $this->assertFalse($colleagueGate->allows('addNote', $private));

            $this->assertTrue($colleagueGate->allows('view', $shared));
            $this->assertFalse($colleagueGate->allows('update', $shared));
            $this->assertFalse($colleagueGate->allows('delete', $shared));
            $this->assertTrue($colleagueGate->allows('addNote', $shared));
        });
    }

    public function test_only_the_author_or_an_admin_can_change_a_note(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        $tenant->run(function () {
            $admin = User::query()->firstOrFail();
            $author = User::factory()->create();
            $colleague = User::factory()->create();
            $note = Note::factory()->create(['user_id' => $author->id]);

            $this->assertTrue(Gate::forUser($author)->allows('update', $note));
            $this->assertTrue(Gate::forUser($author)->allows('delete', $note));
            $this->assertTrue(Gate::forUser($admin)->allows('update', $note));
            $this->assertTrue(Gate::forUser($admin)->allows('delete', $note));
            $this->assertFalse(Gate::forUser($colleague)->allows('update', $note));
            $this->assertFalse(Gate::forUser($colleague)->allows('delete', $note));

            $note->user_id = null;
            $note->save();

            $this->assertFalse(Gate::forUser($author)->allows('update', $note));
            $this->assertFalse(Gate::forUser($colleague)->allows('delete', $note));
            $this->assertTrue(Gate::forUser($admin)->allows('update', $note));
            $this->assertTrue(Gate::forUser($admin)->allows('delete', $note));
        });
    }

    public function test_only_the_importer_or_an_admin_can_view_an_import(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        $tenant->run(function () {
            $admin = User::query()->firstOrFail();
            $importer = User::factory()->create();
            $colleague = User::factory()->create();
            $import = ContactImport::factory()->create(['user_id' => $importer->id]);

            foreach ([$admin, $importer, $colleague] as $user) {
                $this->assertTrue(Gate::forUser($user)->allows('create', ContactImport::class));
            }

            $this->assertTrue(Gate::forUser($admin)->allows('view', $import));
            $this->assertTrue(Gate::forUser($importer)->allows('view', $import));
            $this->assertFalse(Gate::forUser($colleague)->allows('view', $import));

            $import->user_id = null;
            $import->save();

            $this->assertTrue(Gate::forUser($admin)->allows('view', $import));
            $this->assertFalse(Gate::forUser($importer)->allows('view', $import));
            $this->assertFalse(Gate::forUser($colleague)->allows('view', $import));
        });
    }
}
