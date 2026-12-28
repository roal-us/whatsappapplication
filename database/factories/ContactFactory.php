<?php

namespace Database\Factories;

use App\Enums\ConsentStatus;
use App\Models\Contact;
use App\Models\ContactPool;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Contact>
 */
class ContactFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'contact_pool_id' => ContactPool::factory(),
            'name' => fake()->name(),
            'phone' => '923'.fake()->unique()->numerify('#########'),
            'email' => fake()->safeEmail(),
            'city' => fake()->city(),
            'consent_status' => ConsentStatus::OptedIn,
        ];
    }

    public function withoutConsent(): static
    {
        return $this->state(['consent_status' => ConsentStatus::Unknown]);
    }
}
