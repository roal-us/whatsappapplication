<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasOpaqueRouteKey;
use Database\Factories\ContactPoolFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['name', 'description', 'created_by'])]
class ContactPool extends Model
{
    /** @use HasFactory<ContactPoolFactory> */
    use BelongsToCompany, HasFactory, HasOpaqueRouteKey, SoftDeletes;

    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class);
    }

    public function customFields(): HasMany
    {
        return $this->hasMany(ContactCustomField::class)->orderBy('label');
    }

    public function imports(): HasMany
    {
        return $this->hasMany(ContactImport::class);
    }

    public function campaigns(): HasMany
    {
        return $this->hasMany(Campaign::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }
}
