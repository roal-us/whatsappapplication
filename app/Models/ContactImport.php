<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasOpaqueRouteKey;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['company_id', 'contact_pool_id', 'original_name', 'path', 'extension', 'headers', 'mapping', 'options', 'status', 'total_rows', 'processed_rows', 'imported_rows', 'duplicate_rows', 'invalid_rows', 'consented_rows', 'error_message', 'created_by', 'completed_at'])]
#[Hidden(['path'])]
class ContactImport extends Model
{
    use BelongsToCompany, HasOpaqueRouteKey;

    public function pool(): BelongsTo
    {
        return $this->belongsTo(ContactPool::class, 'contact_pool_id')->withTrashed();
    }

    public function errors(): HasMany
    {
        return $this->hasMany(ContactImportError::class);
    }

    protected function casts(): array
    {
        return ['headers' => 'array', 'mapping' => 'array', 'options' => 'array', 'completed_at' => 'datetime'];
    }
}
