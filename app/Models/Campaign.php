<?php

namespace App\Models;

use App\Enums\CampaignStatus;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasOpaqueRouteKey;
use Database\Factories\CampaignFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['company_id', 'name', 'description', 'type', 'status', 'connector_id', 'whatsapp_instance_id', 'contact_pool_id', 'audience_mode', 'message_template_id', 'body_snapshot', 'media_url_snapshot', 'variables', 'sending_options', 'exclude_missing', 'status_reason', 'consecutive_failures', 'scheduled_at', 'validated_at', 'started_at', 'prepared_at', 'completed_at', 'last_activity_at', 'created_by', 'started_by'])]
class Campaign extends Model
{
    /** @use HasFactory<CampaignFactory> */
    use BelongsToCompany, HasFactory, HasOpaqueRouteKey, SoftDeletes;

    protected $attributes = ['status' => 'draft', 'type' => 'marketing', 'exclude_missing' => false];

    public function connector(): BelongsTo
    {
        return $this->belongsTo(Connector::class)->withTrashed();
    }

    public function instance(): BelongsTo
    {
        return $this->belongsTo(WhatsappInstance::class, 'whatsapp_instance_id')->withTrashed();
    }

    public function pool(): BelongsTo
    {
        return $this->belongsTo(ContactPool::class, 'contact_pool_id')->withTrashed();
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(MessageTemplate::class, 'message_template_id')->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function assignees(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    public function selectedContacts(): BelongsToMany
    {
        return $this->belongsToMany(Contact::class, 'campaign_selected_contacts');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(CampaignMessage::class);
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(CampaignContact::class);
    }

    public function statistics(): HasOne
    {
        return $this->hasOne(CampaignStatistic::class);
    }

    public function requiresOptIn(): bool
    {
        return $this->type === 'marketing';
    }

    public function messageBody(): string
    {
        return $this->body_snapshot ?? $this->template?->body ?? '';
    }

    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->can('view all campaigns')) {
            return;
        }

        $query->where(fn (Builder $query) => $query
            ->where('campaigns.created_by', $user->id)
            ->orWhereHas('assignees', fn (Builder $query) => $query->whereKey($user->id)));
    }

    protected function casts(): array
    {
        return [
            'status' => CampaignStatus::class,
            'variables' => 'array',
            'sending_options' => 'array',
            'exclude_missing' => 'boolean',
            'scheduled_at' => 'datetime',
            'validated_at' => 'datetime',
            'started_at' => 'datetime',
            'prepared_at' => 'datetime',
            'completed_at' => 'datetime',
            'last_activity_at' => 'datetime',
        ];
    }
}
