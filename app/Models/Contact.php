<?php

namespace App\Models;

use App\Enums\ConsentStatus;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasOpaqueRouteKey;
use Database\Factories\ContactFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['company_id', 'contact_pool_id', 'name', 'phone', 'email', 'city', 'company', 'category', 'reference', 'custom_fields', 'consent_status', 'created_by'])]
class Contact extends Model
{
    /** @use HasFactory<ContactFactory> */
    use BelongsToCompany, HasFactory, HasOpaqueRouteKey;

    public const STANDARD_FIELDS = ['name', 'phone', 'email', 'city', 'company', 'category', 'reference'];

    public function pool(): BelongsTo
    {
        return $this->belongsTo(ContactPool::class, 'contact_pool_id')->withTrashed();
    }

    public function consents(): HasMany
    {
        return $this->hasMany(ContactConsent::class);
    }

    /** @return array<string, string> Only values that are actually present. */
    public function templateValues(): array
    {
        return array_filter(
            [...($this->custom_fields ?? []), ...$this->only(self::STANDARD_FIELDS)],
            fn ($value) => $value !== null && trim((string) $value) !== '',
        );
    }

    protected function casts(): array
    {
        return ['custom_fields' => 'array', 'consent_status' => ConsentStatus::class];
    }
}
