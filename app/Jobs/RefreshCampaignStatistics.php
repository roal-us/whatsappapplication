<?php

namespace App\Jobs;

use App\Models\Campaign;
use App\Services\CampaignStatisticsService;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RefreshCampaignStatistics implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $timeout = 60;

    public int $uniqueFor = 300;

    public function __construct(public int $campaignId)
    {
        $this->onQueue('reporting');
    }

    public function uniqueId(): string
    {
        return (string) $this->campaignId;
    }

    public function handle(CampaignStatisticsService $statistics): void
    {
        if ($campaign = Campaign::find($this->campaignId)) {
            $statistics->refresh($campaign);
        }
    }
}
