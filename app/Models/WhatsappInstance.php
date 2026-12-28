<?php

namespace App\Models;

use App\Enums\InstanceStatus;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasOpaqueRouteKey;
use Database\Factories\WhatsappInstanceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['company_id', 'connector_id', 'provider_instance_id', 'name', 'status', 'phone_number', 'display_name', 'last_status_at', 'last_error', 'webhook_registered_at', 'next_send_at', 'last_sent_at', 'throttled_until', 'last_throttled_at', 'provider_metadata'])]
class WhatsappInstance extends Model
{
    /** @use HasFactory<WhatsappInstanceFactory> */
    use BelongsToCompany, HasFactory, HasOpaqueRouteKey, SoftDeletes;

    public function connector(): BelongsTo
    {
        return $this->belongsTo(Connector::class)->withTrashed();
    }

    public function campaigns(): HasMany
    {
        return $this->hasMany(Campaign::class);
    }

    /** WaAPI authenticates webhooks with a secret token in the URL, so each instance gets its own. */
    public function webhookToken(): string
    {
        return hash_hmac('sha256', 'instance|'.$this->id, $this->connector->resolvedWebhookSecret());
    }

    public function webhookUrl(): string
    {
        return route('webhooks.waapi', ['instance' => $this->getRouteKey(), 'token' => $this->webhookToken()]);
    }

    protected function casts(): array
    {
        return [
            'status' => InstanceStatus::class,
            'last_status_at' => 'datetime',
            'webhook_registered_at' => 'datetime',
            'next_send_at' => 'datetime',
            'last_sent_at' => 'datetime',
            'throttled_until' => 'datetime',
            'last_throttled_at' => 'datetime',
            'provider_metadata' => 'array',
        ];
    }
}
