<?php

namespace Database\Factories;

use App\Enums\InstanceStatus;
use App\Models\Connector;
use App\Models\WhatsappInstance;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WhatsappInstance>
 */
class WhatsappInstanceFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'connector_id' => Connector::factory(),
            'provider_instance_id' => (string) fake()->unique()->numberBetween(1000, 99999),
            'name' => fake()->company(),
            'status' => InstanceStatus::Ready,
            'phone_number' => '923001234567',
            'last_status_at' => now(),
        ];
    }
}
