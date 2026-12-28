<?php

namespace App\Events;

use App\Enums\CampaignStatus;
use App\Models\Campaign;
use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

class CampaignStatusChanged
{
    use Dispatchable;

    public function __construct(public Campaign $campaign, public CampaignStatus $from, public CampaignStatus $to, public ?string $reason = null, public ?User $user = null) {}
}
