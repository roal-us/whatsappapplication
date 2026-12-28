<?php

namespace App\Models;

use App\Models\Concerns\HasOpaqueRouteKey;
use App\Enums\MessageStatus;
use Database\Factories\CampaignMessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['uuid', 'campaign_id', 'contact_id', 'connector_id', 'whatsapp_instance_id', 'recipient_number', 'recipient_name', 'rendered_message', 'media_url', 'status', 'provider_message_id', 'provider_message_key', 'http_status', 'provider_status', 'error_code', 'error_message', 'attempt_count', 'check_count', 'last_attempt_at', 'next_attempt_at', 'last_checked_at', 'accepted_at', 'sent_at', 'delivered_at', 'read_at'])]
class CampaignMessage extends Model
{
    /** @use HasFactory<CampaignMessageFactory> */
    use HasFactory, HasOpaqueRouteKey;

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class)->withTrashed();
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function instance(): BelongsTo
    {
        return $this->belongsTo(WhatsappInstance::class, 'whatsapp_instance_id')->withTrashed();
    }

    protected function casts(): array
    {
        return [
            'status' => MessageStatus::class,
            'last_attempt_at' => 'datetime',
            'next_attempt_at' => 'datetime',
            'last_checked_at' => 'datetime',
            'accepted_at' => 'datetime',
            'sent_at' => 'datetime',
            'delivered_at' => 'datetime',
            'read_at' => 'datetime',
        ];
    }
}
