<?php

namespace Tests\Tenancy;

use App\Actions\Contacts\AddNote;
use App\Actions\Contacts\CreateContact;
use App\Actions\Users\DeleteUser;
use App\Enums\CentralRole;
use App\Enums\TenantStatus;
use App\Models\CentralAdmin;
use App\Models\Contact;
use App\Models\Note;
use App\Models\Tag;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

class TenantContactPagesTest extends TenantTestCase
{
    public function test_a_user_can_create_edit_and_delete_their_own_contact(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        $tenant->run(function () {
            User::factory()->create([
                'name' => 'Bea',
                'email' => 'bea@acme.test',
                'password' => 'password',
            ]);
            Tag::factory()->create(['name' => 'vip']);
        });

        $this->login('acme.platform.test', 'bea@acme.test');

        $this->get('http://acme.platform.test/app/contacts/create')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tenant/Contacts/Create')
                ->where('tags.0.name', 'vip'));

        $this->followingRedirects()
            ->from('http://acme.platform.test/app/contacts/create')
            ->post('http://acme.platform.test/app/contacts', [
                'name' => 'Ada',
                'phone' => '++1234',
            ])
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tenant/Contacts/Create')
                ->where('errors.phone', 'The phone must contain at least 5 digits and may only use digits, spaces, and + - ( ) .'));

        $created = $this->post('http://acme.platform.test/app/contacts', [
            'name' => '  Ada Lovelace  ',
            'email' => '  Ada@Acme.test  ',
            'phone' => '  +1 (555) 010-1000  ',
            'company' => '  Acme  ',
            'is_shared' => 0,
            'tags' => [' VIP ', 'Client'],
            'owner_id' => 999,
        ]);

        $contactId = $tenant->run(function () {
            $bea = User::query()->where('email', 'bea@acme.test')->firstOrFail();
            $contact = Contact::query()->where('email', 'ada@acme.test')->firstOrFail();

            $this->assertSame($bea->id, $contact->owner_id);
            $this->assertSame('Ada Lovelace', $contact->name);
            $this->assertSame('+1 (555) 010-1000', $contact->phone);
            $this->assertSame('Acme', $contact->company);
            $this->assertFalse($contact->is_shared);
            $this->assertEqualsCanonicalizing(['vip', 'Client'], $contact->tags()->pluck('name')->all());

            return $contact->id;
        });

        $created->assertRedirect('http://acme.platform.test/app/contacts/'.$contactId)
            ->assertSessionHas('success', 'Contact created.');

        $this->get('http://acme.platform.test/app/contacts')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tenant/Contacts/Index')
                ->where('contacts.data.0.id', $contactId)
                ->where('contacts.data.0.owner', null)
                ->where('contacts.data.0.canUpdate', true)
                ->where('contacts.data.0.canDelete', true)
                ->where('contacts.per_page', 15));

        $this->get('http://acme.platform.test/app/contacts/'.$contactId.'/edit')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tenant/Contacts/Edit')
                ->where('contact.email', 'ada@acme.test')
                ->where('canDelete', true));

        $this->put('http://acme.platform.test/app/contacts/'.$contactId, [
            'name' => 'Ada Updated',
            'email' => 'ada@acme.test',
            'phone' => '12345',
            'company' => 'Updated',
            'is_shared' => 1,
            'tags' => ['Client'],
            'owner_id' => 999,
        ])->assertRedirect('http://acme.platform.test/app/contacts/'.$contactId)
            ->assertSessionHas('success', 'Contact updated.');

        $tenant->run(function () use ($contactId) {
            $bea = User::query()->where('email', 'bea@acme.test')->firstOrFail();
            $contact = Contact::query()->findOrFail($contactId);

            $this->assertSame($bea->id, $contact->owner_id);
            $this->assertSame('Ada Updated', $contact->name);
            $this->assertTrue($contact->is_shared);
            $this->assertSame(['Client'], $contact->tags()->pluck('name')->all());
        });

        $this->delete('http://acme.platform.test/app/contacts/'.$contactId)
            ->assertRedirect('http://acme.platform.test/app/contacts')
            ->assertSessionHas('success', 'Contact deleted.');

        $tenant->run(function () use ($contactId) {
            $this->assertNull(Contact::query()->find($contactId));
            $this->assertNotNull(Tag::query()->where('name', 'Client')->first());
        });
    }

    public function test_a_private_contact_is_forbidden_and_a_missing_id_is_not_found(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        $privateId = $tenant->run(function () {
            $owner = User::factory()->create([
                'name' => 'Bea',
                'email' => 'bea@acme.test',
                'password' => 'password',
            ]);
            User::factory()->create([
                'name' => 'Cam',
                'email' => 'cam@acme.test',
                'password' => 'password',
            ]);

            return app(CreateContact::class)($owner, 'Secret', 'secret@acme.test', null, null, false)->id;
        });

        $this->login('acme.platform.test', 'cam@acme.test');

        foreach ([
            ['get', 'app/contacts/'.$privateId],
            ['get', 'app/contacts/'.$privateId.'/edit'],
            ['put', 'app/contacts/'.$privateId],
            ['delete', 'app/contacts/'.$privateId],
            ['post', 'app/contacts/'.$privateId.'/notes'],
        ] as [$method, $path]) {
            $this->{$method}('http://acme.platform.test/'.$path)->assertForbidden();
        }

        $tenant->run(function () use ($privateId) {
            $contact = Contact::query()->findOrFail($privateId);

            $this->assertSame('Secret', $contact->name);
            $this->assertSame(0, $contact->notes()->count());
        });

        foreach ([
            ['get', 'app/contacts/999999'],
            ['get', 'app/contacts/999999/edit'],
            ['put', 'app/contacts/999999'],
            ['delete', 'app/contacts/999999'],
            ['post', 'app/contacts/999999/notes'],
        ] as [$method, $path]) {
            $this->{$method}('http://acme.platform.test/'.$path)->assertNotFound();
        }
    }

    public function test_a_user_can_open_a_shared_contact_and_add_a_note_but_not_edit_it(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        [$sharedId, $noteId, $otherId] = $tenant->run(function () {
            $owner = User::factory()->create([
                'name' => 'Bea',
                'email' => 'bea@acme.test',
                'password' => 'password',
            ]);
            User::factory()->create([
                'name' => 'Cam',
                'email' => 'cam@acme.test',
                'password' => 'password',
            ]);
            $shared = app(CreateContact::class)($owner, 'Shared', 'shared@acme.test', null, 'Acme', true);
            $other = app(CreateContact::class)($owner, 'Other', null, null, null, true);
            $note = app(AddNote::class)($owner, $shared, 'Bea wrote this.');

            return [$shared->id, $note->id, $other->id];
        });

        $this->login('acme.platform.test', 'cam@acme.test');

        $this->get('http://acme.platform.test/app/contacts/'.$sharedId)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tenant/Contacts/Show')
                ->where('contact.owner', 'Bea')
                ->where('contact.is_shared', true)
                ->where('canUpdate', false)
                ->where('canDelete', false)
                ->where('canAddNote', true)
                ->where('contact.notes.0.author', 'Bea')
                ->where('contact.notes.0.body', 'Bea wrote this.')
                ->where('contact.notes.0.canUpdate', false)
                ->where('contact.notes.0.canDelete', false));

        $this->get('http://acme.platform.test/app/contacts/'.$sharedId.'/edit')->assertForbidden();
        $this->put('http://acme.platform.test/app/contacts/'.$sharedId, [
            'name' => 'Hijacked',
            'is_shared' => 0,
        ])->assertForbidden();
        $this->delete('http://acme.platform.test/app/contacts/'.$sharedId)->assertForbidden();

        $this->put('http://acme.platform.test/app/contacts/'.$sharedId.'/notes/'.$noteId, [
            'body' => 'Cam rewrote it.',
        ])->assertForbidden();

        $this->post('http://acme.platform.test/app/contacts/'.$sharedId.'/notes', [
            'body' => '  Cam called.  ',
        ])->assertRedirect('http://acme.platform.test/app/contacts/'.$sharedId)
            ->assertSessionHas('success', 'Note added.');

        $camNoteId = $tenant->run(function () use ($noteId) {
            $original = Note::query()->findOrFail($noteId);
            $this->assertSame('Bea wrote this.', $original->body);

            $cam = User::query()->where('email', 'cam@acme.test')->firstOrFail();
            $added = Note::query()->where('body', 'Cam called.')->firstOrFail();
            $this->assertSame($cam->id, $added->user_id);

            return $added->id;
        });

        $this->put('http://acme.platform.test/app/contacts/'.$otherId.'/notes/'.$camNoteId, [
            'body' => 'Wrong contact.',
        ])->assertNotFound();

        $tenant->run(function () use ($camNoteId) {
            $this->assertSame('Cam called.', Note::query()->findOrFail($camNoteId)->body);
        });

        $this->put('http://acme.platform.test/app/contacts/'.$sharedId.'/notes/'.$camNoteId, [
            'body' => 'Cam called again.',
        ])->assertRedirect('http://acme.platform.test/app/contacts/'.$sharedId);

        $tenant->run(function () use ($camNoteId, $sharedId) {
            $this->assertSame('Cam called again.', Note::query()->findOrFail($camNoteId)->body);
            $this->assertSame('Shared', Contact::query()->findOrFail($sharedId)->name);
        });
    }

    public function test_an_admin_can_manage_every_contact_and_a_deleted_author_becomes_former_user(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'name' => 'Ada Admin',
            'email' => 'ada@acme.test',
        ]);

        [$privateId, $noteId] = $tenant->run(function () {
            $admin = User::query()->where('email', 'ada@acme.test')->firstOrFail();
            $member = User::factory()->create([
                'name' => 'Bea',
                'email' => 'bea@acme.test',
                'password' => 'password',
            ]);
            $private = app(CreateContact::class)($member, 'Secret', 'secret@acme.test', null, null, false);
            $note = app(AddNote::class)($member, $private, 'Bea wrote this.');
            app(DeleteUser::class)($member, $admin);

            return [$private->id, $note->id];
        });

        $this->login('acme.platform.test', 'ada@acme.test');

        $this->get('http://acme.platform.test/admin/contacts')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('contacts.data.0.name', 'Secret')
                ->where('contacts.data.0.owner', 'Ada Admin')
                ->where('contacts.data.0.canUpdate', true));

        $this->get('http://acme.platform.test/admin/contacts/'.$privateId)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('contact.owner', 'Ada Admin')
                ->where('contact.notes.0.author', 'Former user')
                ->where('contact.notes.0.canUpdate', true)
                ->where('contact.notes.0.canDelete', true)
                ->where('canUpdate', true)
                ->where('canDelete', true));

        $this->put('http://acme.platform.test/admin/contacts/'.$privateId.'/notes/'.$noteId, [
            'body' => 'Admin kept the note.',
        ])->assertRedirect('http://acme.platform.test/admin/contacts/'.$privateId);

        $this->put('http://acme.platform.test/admin/contacts/'.$privateId, [
            'name' => 'Secret kept',
            'email' => 'secret@acme.test',
            'is_shared' => 0,
            'tags' => [],
        ])->assertRedirect('http://acme.platform.test/admin/contacts/'.$privateId);

        $tenant->run(function () use ($privateId, $noteId) {
            $admin = User::query()->where('email', 'ada@acme.test')->firstOrFail();
            $contact = Contact::query()->findOrFail($privateId);

            $this->assertSame($admin->id, $contact->owner_id);
            $this->assertSame('Secret kept', $contact->name);
            $this->assertSame('Admin kept the note.', Note::query()->findOrFail($noteId)->body);
            $this->assertNull(Note::query()->findOrFail($noteId)->user_id);
        });
    }

    public function test_the_list_hides_another_users_private_contact(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'name' => 'Ada Admin',
        ]);

        $tagIds = $tenant->run(function () {
            $bea = User::factory()->create([
                'name' => 'Bea',
                'email' => 'bea@acme.test',
                'password' => 'password',
            ]);
            $cam = User::factory()->create([
                'name' => 'Cam',
                'email' => 'cam@acme.test',
                'password' => 'password',
            ]);

            app(CreateContact::class)($bea, 'Alpha Private', 'alpha@acme.test', null, null, false, ['Secret']);
            app(CreateContact::class)($bea, 'Beta Shared', 'beta@acme.test', null, null, true, ['Client']);
            app(CreateContact::class)($cam, 'Gamma Own', null, null, null, false);
            app(CreateContact::class)($cam, '100% done', null, null, null, false);
            app(CreateContact::class)($cam, 'A', null, null, null, false);
            app(CreateContact::class)($cam, 'A_B', null, null, null, false);

            return [
                'secret' => Tag::query()->where('name', 'Secret')->firstOrFail()->id,
                'client' => Tag::query()->where('name', 'Client')->firstOrFail()->id,
            ];
        });

        $this->login('acme.platform.test', 'cam@acme.test');

        $this->get('http://acme.platform.test/app/contacts')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('contacts.data', fn ($rows) => $rows->pluck('name')->all() === ['100% done', 'A', 'A_B', 'Beta Shared', 'Gamma Own'])
                ->where('contacts.data', fn ($rows) => $rows->firstWhere('name', 'Gamma Own')['owner'] === null)
                ->where('contacts.data', fn ($rows) => $rows->firstWhere('name', 'Beta Shared')['owner'] === 'Bea'
                    && $rows->firstWhere('name', 'Beta Shared')['is_shared'] === true
                    && $rows->firstWhere('name', 'Beta Shared')['canUpdate'] === false)
                ->where('tags', fn ($tags) => $tags->pluck('name')->sort()->values()->all() === ['Client', 'Secret']));

        $this->get('http://acme.platform.test/app/contacts?q=alpha')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('contacts.total', 0)
                ->where('filters.q', 'alpha'));

        $this->get('http://acme.platform.test/app/contacts?q='.urlencode('%'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('contacts.data', fn ($rows) => $rows->pluck('name')->all() === ['100% done']));

        $this->get('http://acme.platform.test/app/contacts?q='.urlencode('_'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('contacts.data', fn ($rows) => $rows->pluck('name')->all() === ['A_B']));

        $this->get('http://acme.platform.test/app/contacts?tag='.$tagIds['secret'])
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('contacts.total', 0)
                ->where('filters.tag', (string) $tagIds['secret']));

        $this->get('http://acme.platform.test/app/contacts?q=beta&tag='.$tagIds['client'])
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('contacts.data.0.name', 'Beta Shared')
                ->where('contacts.total', 1));

        $this->login('acme.platform.test', 'admin@example.com');

        $this->get('http://acme.platform.test/admin/contacts?q=alpha')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('contacts.data.0.name', 'Alpha Private')
                ->where('contacts.data.0.owner', 'Bea'));
    }

    public function test_search_and_the_tag_filter_paginate_together(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        $tagId = $tenant->run(function () {
            $bea = User::factory()->create([
                'name' => 'Bea',
                'email' => 'bea@acme.test',
                'password' => 'password',
            ]);
            $cam = User::factory()->create([
                'name' => 'Cam',
                'email' => 'cam@acme.test',
                'password' => 'password',
            ]);

            foreach (range(1, 16) as $number) {
                app(CreateContact::class)(
                    $cam,
                    sprintf('Client %02d', $number),
                    null,
                    null,
                    null,
                    false,
                    ['Client'],
                );
            }

            app(CreateContact::class)($cam, 'Client Plain', null, null, null, false);
            app(CreateContact::class)($cam, 'Other', null, null, null, false, ['Client']);
            app(CreateContact::class)($bea, 'Client Secret', null, null, null, false, ['Client']);
            app(CreateContact::class)($bea, 'Client Shared', null, null, null, true, ['Client']);

            return Tag::query()->where('name', 'Client')->firstOrFail()->id;
        });

        $this->login('acme.platform.test', 'cam@acme.test');

        $this->get('http://acme.platform.test/app/contacts?q=Client&tag='.$tagId)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('contacts.total', 17)
                ->where('contacts.per_page', 15)
                ->where('contacts.current_page', 1)
                ->has('contacts.data', 15)
                ->where('contacts.data.0.name', 'Client 01')
                ->where('contacts.data.14.name', 'Client 15')
                ->where('contacts.data', fn ($rows) => $rows->pluck('name')->doesntContain('Client Secret'))
                ->where('filters.q', 'Client')
                ->where('filters.tag', (string) $tagId)
                ->where('contacts.next_page_url', fn ($url) => is_string($url)
                    && str_contains($url, 'q=Client')
                    && str_contains($url, 'tag='.$tagId)
                    && str_contains($url, 'page=2')));

        $this->get('http://acme.platform.test/app/contacts?q=Client&tag='.$tagId.'&page=2')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('contacts.current_page', 2)
                ->where('contacts.data', fn ($rows) => $rows->pluck('name')->all() === ['Client 16', 'Client Shared'])
                ->where('contacts.data', fn ($rows) => $rows->pluck('name')->doesntContain('Client Secret')));
    }

    public function test_the_same_contact_id_in_another_tenant_is_left_alone(): void
    {
        $acme = $this->createTenant('acme', 'acme.platform.test', [
            'email' => 'ada@acme.test',
        ]);
        $globex = $this->createTenant('globex', 'globex.platform.test', [
            'email' => 'ada@globex.test',
        ]);

        $sharedId = $acme->run(function () {
            $admin = User::query()->where('email', 'ada@acme.test')->firstOrFail();

            return app(CreateContact::class)($admin, 'Acme Person', 'person@acme.test', '12345', 'Acme Co', false, ['Acme'])->id;
        });

        [$globexId, $globexNoteId] = $globex->run(function () {
            $admin = User::query()->where('email', 'ada@globex.test')->firstOrFail();
            $contact = app(CreateContact::class)($admin, 'Globex Person', 'person@globex.test', '12345', 'Globex Co', false, ['Globex']);
            $note = app(AddNote::class)($admin, $contact, 'Globex note.');

            return [$contact->id, $note->id];
        });

        $onlyGlobexId = $globex->run(function () {
            $admin = User::query()->where('email', 'ada@globex.test')->firstOrFail();

            return app(CreateContact::class)($admin, 'Globex Only', null, null, null, false)->id;
        });

        $this->assertSame($sharedId, $globexId);

        $this->login('acme.platform.test', 'ada@acme.test');

        $this->put('http://acme.platform.test/admin/contacts/'.$sharedId, [
            'name' => 'Changed In Acme',
            'email' => 'changed@acme.test',
            'phone' => '12345',
            'company' => 'Acme Co',
            'is_shared' => 0,
            'tags' => ['Acme'],
        ])->assertRedirect('http://acme.platform.test/admin/contacts/'.$sharedId);

        $this->post('http://acme.platform.test/admin/contacts/'.$sharedId.'/notes', [
            'body' => 'Acme note.',
        ])->assertRedirect('http://acme.platform.test/admin/contacts/'.$sharedId);

        $this->delete('http://acme.platform.test/admin/contacts/'.$sharedId)
            ->assertRedirect('http://acme.platform.test/admin/contacts');

        $acme->run(function () use ($sharedId) {
            $this->assertNull(Contact::query()->find($sharedId));
            $this->assertSame(0, Note::query()->count());
        });

        $globex->run(function () use ($globexId, $globexNoteId) {
            $contact = Contact::query()->findOrFail($globexId);

            $this->assertSame('Globex Person', $contact->name);
            $this->assertSame('person@globex.test', $contact->email);
            $this->assertSame('Globex Co', $contact->company);
            $this->assertSame(['Globex'], $contact->tags()->pluck('name')->all());
            $this->assertSame('Globex note.', Note::query()->findOrFail($globexNoteId)->body);
        });

        foreach (['get', 'put', 'delete'] as $method) {
            $this->{$method}('http://acme.platform.test/admin/contacts/'.$onlyGlobexId)
                ->assertNotFound();
        }

        $this->get('http://acme.platform.test/admin/contacts/'.$onlyGlobexId.'/edit')->assertNotFound();
        $this->post('http://acme.platform.test/admin/contacts/'.$onlyGlobexId.'/notes', [
            'body' => 'Nope.',
        ])->assertNotFound();

        $globex->run(function () use ($onlyGlobexId) {
            $this->assertSame('Globex Only', Contact::query()->findOrFail($onlyGlobexId)->name);
            $this->assertSame(0, Note::query()->where('contact_id', $onlyGlobexId)->count());
        });
    }

    public function test_guests_and_a_central_admin_cannot_reach_contacts(): void
    {
        $this->createTenant('acme', 'acme.platform.test');

        foreach ($this->contactRoutes() as [$method, $path]) {
            $this->{$method}('http://acme.platform.test/'.$path)
                ->assertRedirect(route('tenant.login'));
        }

        $this->assertGuest('tenant');

        $this->flushSession();
        $this->app['auth']->forgetGuards();

        CentralAdmin::factory()->create([
            'email' => 'admin@platform.test',
            'password' => 'password',
            'role' => CentralRole::SuperAdmin,
        ]);

        $login = $this->post('http://platform.test/login', [
            'email' => 'admin@platform.test',
            'password' => 'password',
        ]);

        $login->assertRedirect(route('central.dashboard'));

        foreach ($this->contactRoutes() as [$method, $path]) {
            $this->replaySession($login)
                ->{$method}('http://acme.platform.test/'.$path)
                ->assertRedirect(route('tenant.login'));
        }

        $this->assertGuest('tenant');
    }

    public function test_a_suspended_tenant_blocks_contact_routes(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'email' => 'ada@acme.test',
        ]);

        $this->login('acme.platform.test', 'ada@acme.test');

        $tenant->update(['status' => TenantStatus::Suspended]);

        foreach ($this->contactRoutes() as [$method, $path]) {
            $this->{$method}('http://acme.platform.test/'.$path)
                ->assertForbidden()
                ->assertInertia(fn (Assert $page) => $page->component('Tenant/Suspended'));
        }
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    private function contactRoutes(): array
    {
        return [
            ['get', 'admin/contacts'],
            ['get', 'admin/contacts/create'],
            ['post', 'admin/contacts'],
            ['get', 'admin/imports'],
            ['get', 'admin/imports/create'],
            ['post', 'admin/imports'],
            ['get', 'admin/imports/sample'],
            ['get', 'admin/imports/1'],
            ['get', 'admin/contacts/1'],
            ['get', 'admin/contacts/1/edit'],
            ['put', 'admin/contacts/1'],
            ['delete', 'admin/contacts/1'],
            ['post', 'admin/contacts/1/notes'],
            ['put', 'admin/contacts/1/notes/1'],
            ['delete', 'admin/contacts/1/notes/1'],
        ];
    }

    private function login(string $domain, string $email, string $password = 'password'): void
    {
        // The guard keeps the previous user, and a guest redirect stores
        // url.intended. Both would make this login land on the wrong account.
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        $this->post('http://'.$domain.'/login', [
            'email' => $email,
            'password' => $password,
        ])->assertRedirect($this->tenantAreaHome($domain, $email));
    }
}
