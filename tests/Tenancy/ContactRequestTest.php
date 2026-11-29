<?php

namespace Tests\Tenancy;

use App\Http\Requests\Tenant\StoreContactRequest;
use App\Http\Requests\Tenant\StoreNoteRequest;
use App\Http\Requests\Tenant\UpdateContactRequest;
use App\Http\Requests\Tenant\UpdateNoteRequest;
use App\Models\Contact;
use App\Models\Note;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class ContactRequestTest extends TenantTestCase
{
    public function test_store_contact_normalizes_fields_and_rejects_a_duplicate_email(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        $tenant->run(function () {
            $owner = User::factory()->create();
            $other = User::factory()->create();
            Contact::factory()->create([
                'owner_id' => $owner->id,
                'email' => 'ada@acme.test',
            ]);

            $created = $this->validate(StoreContactRequest::class, 'POST', '/contacts', [
                'name' => '  Ada Lovelace  ',
                'email' => '  Bea@Acme.test  ',
                'phone' => '  +1 (555) 010-1000  ',
                'company' => '  Acme  ',
                'is_shared' => true,
                'tags' => ['  Vip  ', str_repeat('c', 30)],
                'owner_id' => $other->id,
            ], $owner);

            $this->assertSame('Ada Lovelace', $created['name']);
            $this->assertSame('bea@acme.test', $created['email']);
            $this->assertSame('+1 (555) 010-1000', $created['phone']);
            $this->assertSame('Acme', $created['company']);
            $this->assertTrue($created['is_shared']);
            $this->assertSame(['Vip', str_repeat('c', 30)], $created['tags']);
            $this->assertArrayNotHasKey('owner_id', $created);

            $blank = $this->validate(StoreContactRequest::class, 'POST', '/contacts', [
                'name' => 'No details',
                'email' => '   ',
                'phone' => '   ',
                'company' => '',
            ], $other);

            $this->assertNull($blank['email']);
            $this->assertNull($blank['phone']);
            $this->assertNull($blank['company']);

            $sameEmail = $this->validate(StoreContactRequest::class, 'POST', '/contacts', [
                'name' => 'Ada',
                'email' => 'ada@acme.test',
                'phone' => '12 345',
            ], $other);

            $this->assertSame('ada@acme.test', $sameEmail['email']);
            $this->assertSame('12 345', $sameEmail['phone']);

            try {
                $this->validate(StoreContactRequest::class, 'POST', '/contacts', [
                    'name' => 'Ada Again',
                    'email' => ' ADA@acme.test ',
                ], $owner);
                $this->fail('A duplicate email was accepted for the same owner.');
            } catch (ValidationException $exception) {
                $this->assertSame(
                    'This owner already has a contact with this email.',
                    $exception->errors()['email'][0],
                );
            }

            $this->assertInvalid(StoreContactRequest::class, 'POST', '/contacts', [
                'name' => str_repeat('a', 121),
                'email' => 'not-an-email',
                'phone' => '1234',
                'company' => str_repeat('b', 121),
                'is_shared' => 'share',
                'tags' => array_fill(0, 11, 'Vip'),
            ], $owner, ['name', 'email', 'phone', 'company', 'is_shared', 'tags']);

            $this->assertInvalid(StoreContactRequest::class, 'POST', '/contacts', [
                'name' => 'Ada',
                'phone' => str_repeat('1', 31),
                'tags' => [str_repeat('t', 31)],
            ], $owner, ['phone', 'tags.0']);

            $this->assertInvalid(StoreContactRequest::class, 'POST', '/contacts', [
                'name' => 'Ada',
                'phone' => '555-CALL',
            ], $owner, ['phone']);

            $this->assertInvalid(StoreContactRequest::class, 'POST', '/contacts', [
                'name' => 'Ada',
                'phone' => '+-().',
            ], $owner, ['phone']);

            $this->assertInvalid(StoreContactRequest::class, 'POST', '/contacts', [
                'name' => 'Ada',
                'phone' => '12-34',
            ], $owner, ['phone']);

            $this->assertInvalid(StoreContactRequest::class, 'POST', '/contacts', [
                'name' => 'Ada',
                'phone' => '++1234',
            ], $owner, ['phone']);
        });
    }

    public function test_update_contact_keeps_the_owners_email_and_follows_the_policy(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        $tenant->run(function () {
            $admin = User::query()->firstOrFail();
            $owner = User::factory()->create();
            $colleague = User::factory()->create();
            $ada = Contact::factory()->create([
                'owner_id' => $owner->id,
                'email' => 'ada@acme.test',
                'is_shared' => false,
            ]);
            Contact::factory()->create([
                'owner_id' => $owner->id,
                'email' => 'bea@acme.test',
            ]);
            $shared = Contact::factory()->shared()->create([
                'owner_id' => $owner->id,
                'email' => 'shared@acme.test',
            ]);

            $updated = $this->validate(UpdateContactRequest::class, 'PUT', '/contacts/{contact}', [
                'name' => '  Ada Lovelace  ',
                'email' => ' ADA@acme.test ',
                'is_shared' => true,
                'owner_id' => $admin->id,
            ], $admin, ['contact' => $ada]);

            $this->assertSame('Ada Lovelace', $updated['name']);
            $this->assertSame('ada@acme.test', $updated['email']);
            $this->assertTrue($updated['is_shared']);
            $this->assertArrayNotHasKey('owner_id', $updated);

            $this->assertInvalid(UpdateContactRequest::class, 'PUT', '/contacts/{contact}', [
                'name' => 'Ada',
                'email' => 'bea@acme.test',
            ], $owner, ['email'], ['contact' => $ada]);

            $this->validate(UpdateContactRequest::class, 'PUT', '/contacts/{contact}', [
                'name' => 'Ada',
                'email' => 'ada@acme.test',
            ], $owner, ['contact' => $ada]);

            try {
                $this->validate(UpdateContactRequest::class, 'PUT', '/contacts/{contact}', [
                    'name' => 'Ada',
                ], $colleague, ['contact' => $ada]);
                $this->fail('A colleague was allowed to update a private contact.');
            } catch (AuthorizationException) {
                $this->addToAssertionCount(1);
            }

            try {
                $this->validate(UpdateContactRequest::class, 'PUT', '/contacts/{contact}', [
                    'name' => 'Shared',
                    'is_shared' => false,
                ], $colleague, ['contact' => $shared]);
                $this->fail('A colleague was allowed to change a shared contact.');
            } catch (AuthorizationException) {
                $this->addToAssertionCount(1);
            }
        });
    }

    public function test_note_requests_follow_who_can_view_and_who_wrote_the_note(): void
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
            $note = Note::factory()->create([
                'contact_id' => $shared->id,
                'user_id' => $colleague->id,
                'body' => 'Original',
            ]);

            $added = $this->validate(StoreNoteRequest::class, 'POST', '/contacts/{contact}/notes', [
                'body' => '  Called on Monday.  ',
            ], $colleague, ['contact' => $shared]);

            $this->assertSame('Called on Monday.', $added['body']);

            $this->validate(StoreNoteRequest::class, 'POST', '/contacts/{contact}/notes', [
                'body' => str_repeat('a', 5000),
            ], $owner, ['contact' => $private]);

            $this->assertInvalid(StoreNoteRequest::class, 'POST', '/contacts/{contact}/notes', [
                'body' => '   ',
            ], $owner, ['body'], ['contact' => $private]);

            $this->assertInvalid(StoreNoteRequest::class, 'POST', '/contacts/{contact}/notes', [
                'body' => str_repeat('a', 5001),
            ], $owner, ['body'], ['contact' => $private]);

            try {
                $this->validate(StoreNoteRequest::class, 'POST', '/contacts/{contact}/notes', [
                    'body' => 'Hello',
                ], $colleague, ['contact' => $private]);
                $this->fail('A colleague was allowed to note a private contact.');
            } catch (AuthorizationException) {
                $this->addToAssertionCount(1);
            }

            $edited = $this->validate(UpdateNoteRequest::class, 'PUT', '/notes/{note}', [
                'body' => '  Called on Tuesday.  ',
            ], $colleague, ['note' => $note]);

            $this->assertSame('Called on Tuesday.', $edited['body']);

            $this->validate(UpdateNoteRequest::class, 'PUT', '/notes/{note}', [
                'body' => 'Admin edit',
            ], $admin, ['note' => $note]);

            try {
                $this->validate(UpdateNoteRequest::class, 'PUT', '/notes/{note}', [
                    'body' => 'Not my note',
                ], $owner, ['note' => $note]);
                $this->fail('The contact owner was allowed to edit someone else\'s note.');
            } catch (AuthorizationException) {
                $this->addToAssertionCount(1);
            }
        });
    }

    /**
     * @param  class-string<FormRequest>  $requestClass
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $parameters
     * @return array<string, mixed>
     */
    private function validate(string $requestClass, string $method, string $uri, array $input, User $actor, array $parameters = []): array
    {
        $request = $this->makeRequest($requestClass, $method, $uri, $input, $actor, $parameters);
        $request->validateResolved();

        return $request->validated();
    }

    /**
     * @param  class-string<FormRequest>  $requestClass
     * @param  array<string, mixed>  $input
     * @param  list<string>  $fields
     * @param  array<string, mixed>  $parameters
     */
    private function assertInvalid(string $requestClass, string $method, string $uri, array $input, User $actor, array $fields, array $parameters = []): void
    {
        try {
            $this->validate($requestClass, $method, $uri, $input, $actor, $parameters);
            $this->fail('Invalid input was accepted.');
        } catch (ValidationException $exception) {
            foreach ($fields as $field) {
                $this->assertArrayHasKey($field, $exception->errors());
            }
        }
    }

    /**
     * @param  class-string<FormRequest>  $requestClass
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $parameters
     */
    private function makeRequest(string $requestClass, string $method, string $uri, array $input, User $actor, array $parameters): FormRequest
    {
        $path = preg_replace('/\{[^}]+\}/', '1', $uri);

        /** @var FormRequest $request */
        $request = $requestClass::create('http://acme.platform.test'.$path, $method, $input);
        $request->setContainer($this->app);
        $request->setRedirector($this->app->make('redirect'));

        $route = (new Route($method, $uri, []))->bind($request);
        foreach ($parameters as $name => $value) {
            $route->setParameter($name, $value);
        }
        $request->setRouteResolver(fn () => $route);
        $request->setUserResolver(fn ($guard = null) => $actor);

        Auth::shouldUse('tenant');
        Auth::guard('tenant')->setUser($actor);

        return $request;
    }
}
