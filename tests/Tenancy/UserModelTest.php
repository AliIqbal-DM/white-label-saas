<?php

namespace Tests\Tenancy;

use App\Enums\TenantRole;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class UserModelTest extends TenantTestCase
{
    public function test_role_is_required_and_defaults_to_user(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        $column = $tenant->run(function () {
            return DB::selectOne(
                'select IS_NULLABLE as nullable, COLUMN_DEFAULT as default_value
                 from information_schema.COLUMNS
                 where TABLE_SCHEMA = database()
                   and TABLE_NAME = ?
                   and COLUMN_NAME = ?',
                ['users', 'role'],
            );
        });

        $this->assertNotNull($column);
        $this->assertSame('NO', $column->nullable);
        $this->assertSame('user', $column->default_value);
    }

    public function test_role_cannot_be_mass_assigned(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        $tenant->run(function () {
            $created = User::query()->create([
                'name' => 'Ada',
                'email' => 'ada@acme.test',
                'password' => 'password',
                'role' => TenantRole::Admin,
            ]);

            $this->assertTrue($created->refresh()->isUser());

            $created->update([
                'role' => TenantRole::Admin,
            ]);

            $this->assertTrue($created->refresh()->isUser());
        });
    }

    public function test_factory_states_set_the_role(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        $tenant->run(function () {
            $admin = User::factory()->admin()->create();
            $user = User::factory()->user()->create();

            $this->assertTrue($admin->isAdmin());
            $this->assertFalse($admin->isUser());
            $this->assertTrue($user->isUser());
            $this->assertFalse($user->isAdmin());
        });
    }
}
