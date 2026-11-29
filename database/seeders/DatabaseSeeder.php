<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Local demo: central admins, then two branded tenants.
     * The password on every demo account is "password".
     */
    public function run(): void
    {
        $this->call([
            CentralAdminSeeder::class,
            DemoTenantsSeeder::class,
        ]);
    }
}
