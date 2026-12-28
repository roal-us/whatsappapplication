<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AlertIncident extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_open' => 'boolean', 'last_notified_at' => 'datetime', 'resolved_at' => 'datetime'];
    }
}
