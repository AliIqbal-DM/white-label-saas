<?php

namespace Tests\Tenancy;

use App\Actions\Users\CreateUser;
use App\Enums\TenantRole;
use App\Http\Requests\Tenant\DeleteUserRequest;
use App\Http\Requests\Tenant\SetUserPasswordRequest;
use App\Http\Requests\Tenant\StoreUserRequest;
use App\Http\Requests\Tenant\UpdateOwnPasswordRequest;
use App\Http\Requests\Tenant\UpdateOwnProfileRequest;
use App\Http\Requests\Tenant\UpdateUserRequest;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class UserRequestTest extends TenantTestCase
{
    public function test_store_user_normalizes_email_and_checks_role_and_password(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        $tenant->run(function () {
            $admin = User::query()->firstOrFail();
            app(CreateUser::class)('Bea', 'bea@acme.test', TenantRole::User, 'password');

            $created = $this->validate(StoreUserRequest::class, 'POST', '/users', [
                'name' => 'Ada',
                'email' => '  Ada@Acme.test  ',
                'role' => TenantRole::User->value,
                'password' => 'password',
                'password_confirmation' => 'password',
            ], $admin);

            $this->assertSame('ada@acme.test', $created['email']);

            $this->assertInvalid(StoreUserRequest::class, 'POST', '/users', [
                'name' => 'Ada',
                'email' => 'bea@acme.test',
                'role' => 'owner',
                'password' => 'short',
                'password_confirmation' => 'password',
            ], $admin, ['email', 'role', 'password']);

            try {
                $this->validate(StoreUserRequest::class, 'POST', '/users', [
                    'name' => 'Cam',
                    'email' => 'cam@acme.test',
                    'role' => TenantRole::User->value,
                    'password' => 'password',
                    'password_confirmation' => 'password',
                ], User::factory()->user()->create());
                $this->fail('A tenant user was allowed to create a user.');
            } catch (AuthorizationException) {
                $this->addToAssertionCount(1);
            }
        });
    }

    public function test_update_user_keeps_their_own_email(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        $tenant->run(function () {
            $admin = User::query()->firstOrFail();
            $ada = app(CreateUser::class)('Ada', 'ada@acme.test', TenantRole::User, 'password');
            app(CreateUser::class)('Bea', 'bea@acme.test', TenantRole::User, 'password');

            $updated = $this->validate(UpdateUserRequest::class, 'PUT', '/users/{user}', [
                'name' => 'Ada Lovelace',
                'email' => ' ADA@acme.test ',
                'role' => TenantRole::Admin->value,
            ], $admin, ['user' => $ada]);

            $this->assertSame('ada@acme.test', $updated['email']);
            $this->assertSame(TenantRole::Admin->value, $updated['role']);

            $this->assertInvalid(UpdateUserRequest::class, 'PUT', '/users/{user}', [
                'name' => 'Ada',
                'email' => 'bea@acme.test',
                'role' => TenantRole::User->value,
            ], $admin, ['email'], ['user' => $ada]);
        });
    }

    public function test_own_profile_cannot_change_role_and_requires_the_current_password(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'email' => 'ada@acme.test',
        ]);

        $tenant->run(function () {
            $ada = User::query()->where('email', 'ada@acme.test')->firstOrFail();
            app(CreateUser::class)('Bea', 'bea@acme.test', TenantRole::User, 'password');

            $updated = $this->validate(UpdateOwnProfileRequest::class, 'PUT', '/account', [
                'name' => 'Ada Lovelace',
                'email' => '  Ada@Acme.test ',
                'current_password' => 'password',
            ], $ada);

            $this->assertSame('ada@acme.test', $updated['email']);
            $this->assertArrayNotHasKey('role', $updated);

            $this->assertInvalid(UpdateOwnProfileRequest::class, 'PUT', '/account', [
                'name' => 'Ada',
                'email' => 'bea@acme.test',
                'current_password' => 'wrong-password',
                'role' => TenantRole::User->value,
            ], $ada, ['email', 'current_password', 'role']);

            $password = $this->validate(UpdateOwnPasswordRequest::class, 'PUT', '/account/password', [
                'current_password' => 'password',
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ], $ada);

            $this->assertSame('new-password', $password['password']);

            $this->assertInvalid(UpdateOwnPasswordRequest::class, 'PUT', '/account/password', [
                'current_password' => 'wrong-password',
                'password' => 'new-password',
                'password_confirmation' => 'different',
                'role' => TenantRole::Admin->value,
            ], $ada, ['current_password', 'password', 'role']);
        });
    }

    public function test_delete_and_password_reset_follow_the_user_policy(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        $tenant->run(function () {
            $admin = User::query()->firstOrFail();
            $member = User::factory()->user()->create();

            $this->validate(SetUserPasswordRequest::class, 'PUT', '/users/{user}/password', [
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ], $admin, ['user' => $member]);

            $this->validate(DeleteUserRequest::class, 'DELETE', '/users/{user}', [], $admin, ['user' => $member]);

            try {
                $this->validate(DeleteUserRequest::class, 'DELETE', '/users/{user}', [], $admin, ['user' => $admin]);
                $this->fail('An admin was allowed to delete themselves.');
            } catch (AuthorizationException) {
                $this->addToAssertionCount(1);
            }

            try {
                $this->validate(SetUserPasswordRequest::class, 'PUT', '/users/{user}/password', [
                    'password' => 'new-password',
                    'password_confirmation' => 'new-password',
                ], $member, ['user' => $admin]);
                $this->fail('A tenant user was allowed to reset a password.');
            } catch (AuthorizationException) {
                $this->addToAssertionCount(1);
            }

            try {
                $this->validate(SetUserPasswordRequest::class, 'PUT', '/users/{user}/password', [
                    'password' => 'new-password',
                    'password_confirmation' => 'new-password',
                ], $admin, ['user' => $admin]);
                $this->fail('An admin was allowed to reset their own password.');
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
