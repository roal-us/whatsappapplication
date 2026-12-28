<?php

namespace Database\Factories;

use App\Models\ContactPool;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ContactPool>
 */
class ContactPoolFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['name' => fake()->unique()->words(3, true), 'description' => fake()->sentence()];
    }
}
