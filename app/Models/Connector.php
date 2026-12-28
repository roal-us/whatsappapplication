<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasOpaqueRouteKey;
use Database\Factories\ConnectorFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['company_id', 'name', 'provider', 'credential_source', 'base_url', 'api_key', 'webhook_secret', 'is_active', 'last_tested_at', 'last_test_status', 'last_test_message', 'created_by'])]
#[Hidden(['api_key', 'webhook_secret'])]
class Connector extends Model
{
    /** @use HasFactory<ConnectorFactory> */
    use BelongsToCompany, HasFactory, HasOpaqueRouteKey, SoftDeletes;

    public function instances(): HasMany
    {
        return $this->hasMany(WhatsappInstance::class);
    }

    public function usesEnvironment(): bool
    {
        return $this->credential_source === 'environment';
    }

    public function resolvedApiKey(): ?string
    {
        return $this->usesEnvironment() ? config('services.waapi.key') : $this->api_key;
    }

    public function resolvedBaseUrl(): string
    {
        return rtrim((string) ($this->usesEnvironment() ? config('services.waapi.base_url') : $this->base_url), '/');
    }

    public function resolvedWebhookSecret(): string
    {
        $secret = $this->usesEnvironment() ? config('services.waapi.webhook_secret') : $this->webhook_secret;

        return $secret ?: hash('sha256', 'webhook|'.config('app.key'));
    }

    protected function casts(): array
    {
        return ['api_key' => 'encrypted', 'webhook_secret' => 'encrypted', 'is_active' => 'boolean', 'last_tested_at' => 'datetime'];
    }
}
