<?php

namespace App\Models;

use App\Enums\ConsentStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['contact_id', 'status', 'source', 'consented_at', 'recorded_by'])]
class ContactConsent extends Model
{
    protected function casts(): array
    {
        return ['status' => ConsentStatus::class, 'consented_at' => 'datetime'];
    }
}
