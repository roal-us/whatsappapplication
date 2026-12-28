<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ContactImportError extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['row_data' => 'array'];
    }
}
