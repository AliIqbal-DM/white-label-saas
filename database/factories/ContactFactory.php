<?php

namespace Database\Factories;

use App\Models\Contact;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Contact>
 */
class ContactFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'owner_id' => User::factory(),
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => fake()->numerify('+1 ### ### ####'),
            'company' => Str::limit(fake()->company(), 120, ''),
            'is_shared' => false,
        ];
    }

    public function shared(): static
    {
        return $this->state(fn () => [
            'is_shared' => true,
        ]);
    }
}
