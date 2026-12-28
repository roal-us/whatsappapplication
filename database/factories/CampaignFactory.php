<?php

namespace Database\Factories;

use App\Enums\CampaignStatus;
use App\Models\Campaign;
use App\Models\ContactPool;
use App\Models\MessageTemplate;
use App\Models\WhatsappInstance;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Campaign>
 */
class CampaignFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(3, true),
            'type' => 'marketing',
            'status' => CampaignStatus::Draft,
            'whatsapp_instance_id' => WhatsappInstance::factory(),
            'connector_id' => fn (array $attributes) => WhatsappInstance::find($attributes['whatsapp_instance_id'])?->connector_id,
            'contact_pool_id' => ContactPool::factory(),
            'message_template_id' => MessageTemplate::factory(),
        ];
    }

    public function processing(): static
    {
        return $this->state(['status' => CampaignStatus::Processing, 'started_at' => now(), 'prepared_at' => now(), 'body_snapshot' => 'Hello {{name}}']);
    }
}
