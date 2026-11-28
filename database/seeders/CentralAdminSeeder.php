<?php

namespace Database\Seeders;

use App\Enums\CentralRole;
use App\Models\CentralAdmin;
use Illuminate\Database\Seeder;

class CentralAdminSeeder extends Seeder
{
    /**
     * Seed the central admin used for local login.
     */
    public function run(): void
    {
        CentralAdmin::query()->updateOrCreate(
            ['email' => 'admin@platform.test'],
            [
                'name' => 'Platform Admin',
                'password' => 'password',
                'role' => CentralRole::SuperAdmin,
            ],
        );

        CentralAdmin::query()->updateOrCreate(
            ['email' => 'support@platform.test'],
            [
                'name' => 'Platform Support',
                'password' => 'password',
                'role' => CentralRole::Support,
            ],
        );
    }
}
