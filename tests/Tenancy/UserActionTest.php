<?php

namespace Tests\Tenancy;

use App\Actions\Users\CreateUser;
use App\Actions\Users\DeleteUser;
use App\Actions\Users\UpdateUser;
use App\Enums\TenantRole;
use App\Exceptions\LastAdminException;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class UserActionTest extends TenantTestCase
{
    public function test_an_admin_can_create_a_user_with_a_role(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        $user = $tenant->run(function () {
            return app(CreateUser::class)(
                '  Ada Lovelace  ',
                '  Ada@Acme.test  ',
                TenantRole::Admin,
                'password',
            );
        });

        $this->assertSame('Ada Lovelace', $user->name);
        $this->assertSame('ada@acme.test', $user->email);
        $this->assertTrue($user->isAdmin());
        $this->assertTrue(Hash::check('password', $user->password));
    }

    public function test_email_is_unique_inside_a_tenant_and_reusable_in_another(): void
    {
        $acme = $this->createTenant('acme', 'acme.platform.test');
        $globex = $this->createTenant('globex', 'globex.platform.test');

        $acme->run(function () {
            app(CreateUser::class)('Ada', 'ada@example.com', TenantRole::User, 'password');

            try {
                app(CreateUser::class)('Ada Again', ' ADA@example.com ', TenantRole::Admin, 'password');
                $this->fail('A duplicate email was accepted.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('email', $exception->errors());
            }

            $this->assertSame(1, User::query()->where('email', 'ada@example.com')->count());
        });

        $created = $globex->run(function () {
            return app(CreateUser::class)('Ada', 'ada@example.com', TenantRole::User, 'password');
        });

        $this->assertSame('ada@example.com', $created->email);
    }

    public function test_updating_a_user_keeps_their_own_email_and_rejects_someone_elses(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        $tenant->run(function () {
            $ada = app(CreateUser::class)('Ada', 'ada@acme.test', TenantRole::User, 'password');
            app(CreateUser::class)('Bea', 'bea@acme.test', TenantRole::User, 'password');

            $updated = app(UpdateUser::class)($ada, 'Ada Lovelace', ' ada@acme.test ', TenantRole::User);

            $this->assertSame('Ada Lovelace', $updated->name);
            $this->assertSame('ada@acme.test', $updated->email);
            $this->assertTrue($updated->isUser());

            try {
                app(UpdateUser::class)($ada, 'Ada', 'bea@acme.test', TenantRole::User);
                $this->fail('Another user\'s email was accepted.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('email', $exception->errors());
            }

            $this->assertSame('ada@acme.test', $ada->refresh()->email);
        });
    }

    public function test_the_only_admin_cannot_be_deleted_or_demoted(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'name' => 'Only Admin',
        ]);

        $tenant->run(function () {
            $admin = User::query()->where('email', 'admin@example.com')->firstOrFail();
            $member = app(CreateUser::class)('Ada', 'ada@acme.test', TenantRole::User, 'password');

            try {
                app(DeleteUser::class)($admin, $admin);
                $this->fail('The only admin was deleted.');
            } catch (LastAdminException) {
                $this->assertTrue($admin->refresh()->isAdmin());
            }

            try {
                app(UpdateUser::class)($admin, 'Renamed', $admin->email, TenantRole::User);
                $this->fail('The only admin was demoted.');
            } catch (LastAdminException) {
                $admin->refresh();
                $this->assertSame('Only Admin', $admin->name);
                $this->assertTrue($admin->isAdmin());
            }

            app(DeleteUser::class)($member, $admin);

            $this->assertNull(User::query()->find($member->id));
            $this->assertTrue($admin->refresh()->isAdmin());
        });
    }

    public function test_an_admin_can_be_deleted_or_demoted_when_another_admin_exists(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        $tenant->run(function () {
            $first = User::query()->where('email', 'admin@example.com')->firstOrFail();
            $second = app(CreateUser::class)('Bea', 'bea@acme.test', TenantRole::Admin, 'password');

            $demoted = app(UpdateUser::class)($first, 'Ada', 'ada@acme.test', TenantRole::User);

            $this->assertTrue($demoted->isUser());
            $this->assertTrue($second->refresh()->isAdmin());

            $third = app(CreateUser::class)('Cam', 'cam@acme.test', TenantRole::Admin, 'password');

            app(DeleteUser::class)($second, $third);

            $this->assertNull(User::query()->find($second->id));
            $this->assertTrue($third->refresh()->isAdmin());
            $this->assertTrue($demoted->refresh()->isUser());
        });
    }
}
