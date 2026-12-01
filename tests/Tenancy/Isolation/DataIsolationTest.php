<?php

namespace Tests\Tenancy\Isolation;

use App\Actions\Contacts\AddNote;
use App\Actions\Contacts\CreateContact;
use App\Actions\Users\CreateUser;
use App\Enums\TenantRole;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;

class DataIsolationTest extends IsolationTestCase
{
    public function test_lists_search_tag_filters_and_dashboard_counts_stay_in_one_tenant(): void
    {
        $this->tenants();
        $ids = $this->seedContacts();
        $onlyGlobexUserId = $this->globex->run(function () {
            return (int) User::factory()->user()->create([
                'name' => 'Globex Only User',
                'email' => 'only-user@globex.test',
                'password' => 'password',
            ])->id;
        });
        $this->assertNull($this->acme->run(fn () => User::query()->find($onlyGlobexUserId)));

        $this->assertSame($ids['acme']['contact'], $ids['globex']['contact']);
        $this->assertSame($ids['acme']['tag'], $ids['globex']['tag']);
        $this->assertSame($ids['acme']['user'], $ids['globex']['user']);

        $acme = $this->login('acme.platform.test', 'ada@acme.test');
        $acme->assertRedirect(route('tenant.admin.dashboard'));

        $this->replaySession($acme)
            ->get('http://acme.platform.test/admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('contactCount', 1));

        $this->replaySession($acme)
            ->get('http://acme.platform.test/admin/contacts')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('contacts.data', 1)
                ->where('contacts.data.0.name', 'Acme Person')
                ->where('contacts.data.0.email', 'person@acme.test')
                ->where('tags', fn ($tags) => collect($tags)->pluck('name')->all() === ['AcmeTag']));

        $this->replaySession($acme)
            ->get('http://acme.platform.test/admin/contacts?q=Globex')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('contacts.data', 0));

        $this->replaySession($acme)
            ->get('http://acme.platform.test/admin/contacts?tag='.$ids['globex']['tag'])
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('contacts.data', 1)
                ->where('contacts.data.0.name', 'Acme Person'));

        $this->replaySession($acme)
            ->get('http://acme.platform.test/admin/contacts/'.$ids['acme']['contact'])
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('contact.name', 'Acme Person')
                ->where('contact.notes.0.body', 'Acme note.')
                ->where('contact.tags.0.name', 'AcmeTag'));

        $this->replaySession($acme)
            ->get('http://acme.platform.test/admin/users?search=Gina')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('users.data', 0));

        $this->replaySession($acme)
            ->get('http://acme.platform.test/admin/users/'.$ids['acme']['user'].'/edit')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('user.name', 'Bea')
                ->where('user.email', 'bea@acme.test'));

        $this->replaySession($acme)
            ->get('http://acme.platform.test/admin/users/'.$onlyGlobexUserId.'/edit')
            ->assertNotFound();

        $globex = $this->login('globex.platform.test', 'gus@globex.test');
        $globex->assertRedirect(route('tenant.admin.dashboard'));

        $this->replaySession($globex)
            ->get('http://globex.platform.test/admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('contactCount', 2));

        $this->replaySession($globex)
            ->get('http://globex.platform.test/admin/contacts')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('contacts.data', 2)
                ->where('contacts.data', fn ($rows) => collect($rows)->pluck('name')->sort()->values()->all() === ['Globex Only', 'Globex Person'])
                ->where('tags', fn ($tags) => collect($tags)->pluck('name')->sort()->values()->all() === ['GlobexOnly', 'GlobexTag']));

        $this->replaySession($globex)
            ->get('http://globex.platform.test/admin/contacts?q=Acme')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('contacts.data', 0));

        $this->replaySession($globex)
            ->get('http://globex.platform.test/admin/contacts?tag='.$ids['acme']['tag'])
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('contacts.data', 1)
                ->where('contacts.data.0.name', 'Globex Person'));

        $this->replaySession($globex)
            ->get('http://globex.platform.test/admin/contacts/'.$ids['globex']['contact'])
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('contact.name', 'Globex Person')
                ->where('contact.notes.0.body', 'Globex note.')
                ->where('contact.tags.0.name', 'GlobexTag'));

        $this->replaySession($globex)
            ->get('http://globex.platform.test/admin/users?search=Bea')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('users.data', 0));

        $this->replaySession($globex)
            ->get('http://globex.platform.test/admin/users/'.$ids['globex']['user'].'/edit')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('user.name', 'Gina')
                ->where('user.email', 'gina@globex.test'));

        $this->replaySession($globex)
            ->get('http://acme.platform.test/admin/contacts/'.$ids['acme']['contact'])
            ->assertRedirect(route('tenant.login'));
    }

    public function test_central_and_tenant_databases_keep_their_own_tables(): void
    {
        $this->tenants();

        $central = $this->centralConnection();

        $this->assertTrue(Schema::connection($central)->hasTable('tenants'));
        $this->assertTrue(Schema::connection($central)->hasTable('domains'));
        $this->assertTrue(Schema::connection($central)->hasTable('central_admins'));
        $this->assertTrue(Schema::connection($central)->hasTable('impersonation_logs'));
        $this->assertFalse(Schema::connection($central)->hasTable('contacts'));
        $this->assertFalse(Schema::connection($central)->hasTable('notes'));
        $this->assertFalse(Schema::connection($central)->hasTable('tags'));

        foreach ([$this->acme, $this->globex] as $tenant) {
            $tenant->run(function () {
                $this->assertTrue(Schema::hasTable('contacts'));
                $this->assertTrue(Schema::hasTable('notes'));
                $this->assertTrue(Schema::hasTable('tags'));
                $this->assertTrue(Schema::hasTable('users'));
                $this->assertFalse(Schema::hasTable('tenants'));
                $this->assertFalse(Schema::hasTable('domains'));
                $this->assertFalse(Schema::hasTable('central_admins'));
                $this->assertFalse(Schema::hasTable('impersonation_logs'));
            });
        }
    }

    public function test_the_same_email_is_a_different_account_in_each_tenant(): void
    {
        $this->tenants();

        $this->acme->run(function () {
            app(CreateUser::class)('Sam Acme', 'sam@shared.test', TenantRole::User, 'password');
        });
        $this->globex->run(function () {
            app(CreateUser::class)('Sam Globex', 'sam@shared.test', TenantRole::User, 'password');
        });

        $acmeId = $this->userId($this->acme, 'sam@shared.test');
        $globexId = $this->userId($this->globex, 'sam@shared.test');
        $this->assertSame($acmeId, $globexId);

        $acme = $this->login('acme.platform.test', 'sam@shared.test');
        $acme->assertRedirect(route('tenant.app.dashboard'));

        $this->replaySession($acme)
            ->get('http://acme.platform.test/app')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.name', 'Sam Acme')
                ->where('auth.user.email', 'sam@shared.test'));

        $this->replaySession($acme)
            ->get('http://globex.platform.test/app')
            ->assertRedirect(route('tenant.login'));

        $globex = $this->login('globex.platform.test', 'sam@shared.test');
        $globex->assertRedirect(route('tenant.app.dashboard'));

        $this->replaySession($globex)
            ->get('http://globex.platform.test/app')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.name', 'Sam Globex')
                ->where('auth.user.email', 'sam@shared.test'));

        $this->acme->run(function () {
            $this->assertSame('Sam Acme', User::query()->where('email', 'sam@shared.test')->value('name'));
        });
        $this->globex->run(function () {
            $this->assertSame('Sam Globex', User::query()->where('email', 'sam@shared.test')->value('name'));
        });
    }

    /**
     * @return array<string, array{contact: int, tag: int, user: int, only?: int}>
     */
    private function seedContacts(): array
    {
        $acme = $this->acme->run(function () {
            $admin = User::query()->where('email', 'ada@acme.test')->firstOrFail();
            $contact = app(CreateContact::class)($admin, 'Acme Person', 'person@acme.test', null, 'Acme Co', true, ['AcmeTag']);
            app(AddNote::class)($admin, $contact, 'Acme note.');

            return [
                'contact' => (int) $contact->id,
                'tag' => (int) $contact->tags()->value('id'),
                'user' => (int) User::query()->where('email', 'bea@acme.test')->value('id'),
            ];
        });

        $globex = $this->globex->run(function () {
            $admin = User::query()->where('email', 'gus@globex.test')->firstOrFail();
            $contact = app(CreateContact::class)($admin, 'Globex Person', 'person@globex.test', null, 'Globex Co', true, ['GlobexTag']);
            app(AddNote::class)($admin, $contact, 'Globex note.');
            $only = app(CreateContact::class)($admin, 'Globex Only', 'only@globex.test', null, null, true, ['GlobexOnly']);

            return [
                'contact' => (int) $contact->id,
                'tag' => (int) $contact->tags()->value('id'),
                'user' => (int) User::query()->where('email', 'gina@globex.test')->value('id'),
                'only' => (int) $only->id,
            ];
        });

        return ['acme' => $acme, 'globex' => $globex];
    }
}
