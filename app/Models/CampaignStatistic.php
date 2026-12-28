<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CampaignStatistic extends Model
{
    protected $primaryKey = 'campaign_id';

    public $incrementing = false;

    protected $guarded = [];
}
