<?php

namespace Database\Factories;

use App\Models\Connector;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Connector>
 */
class ConnectorFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'name' => 'WaAPI '.fake()->unique()->word(),
            'provider' => 'waapi',
            'credential_source' => 'database',
            'base_url' => 'https://waapi.app/api/v1',
            'api_key' => 'test-api-key',
            'webhook_secret' => 'test-webhook-secret',
            'is_active' => true,
        ];
    }
}
