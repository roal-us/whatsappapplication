<?php

namespace Database\Factories;

use App\Enums\MessageStatus;
use App\Models\Campaign;
use App\Models\CampaignMessage;
use App\Models\Contact;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<CampaignMessage>
 */
class CampaignMessageFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'uuid' => fn () => (string) Str::uuid(),
            'campaign_id' => Campaign::factory()->processing(),
            'contact_id' => fn (array $attributes) => Contact::factory()->create(['contact_pool_id' => Campaign::find($attributes['campaign_id'])->contact_pool_id])->id,
            'connector_id' => fn (array $attributes) => Campaign::find($attributes['campaign_id'])->connector_id,
            'whatsapp_instance_id' => fn (array $attributes) => Campaign::find($attributes['campaign_id'])->whatsapp_instance_id,
            'recipient_number' => fn (array $attributes) => Contact::find($attributes['contact_id'])->phone,
            'recipient_name' => fake()->name(),
            'rendered_message' => 'Hello there',
            'status' => MessageStatus::Pending,
        ];
    }
}
