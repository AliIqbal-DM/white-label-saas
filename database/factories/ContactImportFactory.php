<?php

namespace Database\Factories;

use App\Enums\ImportStatus;
use App\Models\ContactImport;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ContactImport>
 */
class ContactImportFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'original_filename' => 'contacts.csv',
            'stored_path' => 'imports/contacts.csv',
            'status' => ImportStatus::Pending,
            'total_rows' => 0,
            'imported_count' => 0,
            'skipped_count' => 0,
            'error_message' => null,
            'started_at' => null,
            'finished_at' => null,
        ];
    }
}
