<?php

namespace App\Listeners;

use App\Enums\CampaignStatus;
use App\Events\CampaignStatusChanged;
use App\Services\ActivityLogger;
use App\Services\AlertService;

class RecordCampaignStatusChange
{
    public function __construct(private ActivityLogger $activity, private AlertService $alerts) {}

    public function handle(CampaignStatusChanged $event): void
    {
        $campaign = $event->campaign;
        $this->activity->log('campaign '.$event->to->value, 'campaigns', "Campaign \"{$campaign->name}\" moved from {$event->from->value} to {$event->to->value}.", $campaign, array_filter(['reason' => $event->reason]), $event->user);

        [$type, $severity] = match ($event->to) {
            CampaignStatus::Paused => ['campaign_paused', 'warning'],
            CampaignStatus::Completed => ['campaign_completed', 'success'],
            CampaignStatus::Cancelled => ['campaign_cancelled', 'info'],
            CampaignStatus::Failed => ['campaign_failed', 'critical'],
            default => [null, null],
        };

        if ($type) {
            $this->alerts->raise($type, "campaign:{$campaign->id}:{$event->to->value}:".now()->timestamp, "Campaign {$event->to->value}: {$campaign->name}", $event->reason ?? "The campaign is now {$event->to->value}.", $severity, route('campaigns.show', $campaign), 'manage settings', $campaign->creator);
        }
    }
}
