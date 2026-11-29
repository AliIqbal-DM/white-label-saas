<?php

namespace Tests\Tenancy;

use App\Enums\CentralRole;
use App\Models\CentralAdmin;
use Database\Seeders\CentralAdminSeeder;
use Illuminate\Support\Facades\Hash;

class CentralAdminSeederTest extends TenantTestCase
{
    public function test_the_seeder_creates_a_support_admin(): void
    {
        $this->app->make(CentralAdminSeeder::class)->run();

        $support = CentralAdmin::query()->where('email', 'support@platform.test')->first();

        $this->assertNotNull($support);
        $this->assertSame('Platform Support', $support->name);
        $this->assertSame(CentralRole::Support, $support->role);
        $this->assertTrue(Hash::check('password', $support->password));
    }
}
