<?php

namespace App\Console\Commands;

use App\Enums\CampaignStatus;
use App\Enums\MessageStatus;
use App\Exceptions\ProviderException;
use App\Jobs\PrepareCampaignRecipients;
use App\Jobs\ReconcileMessage;
use App\Jobs\RefreshCampaignStatistics;
use App\Models\Campaign;
use App\Models\CampaignMessage;
use App\Services\CampaignService;
use App\Services\HealthService;
use App\Services\MessageReconciler;
use App\Services\MessageSender;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

#[Signature('campaigns:tick')]
#[Description('Launch due campaigns, recover interrupted work and refresh delivery statuses')]
class CampaignTick extends Command
{
    private const STATUS_POLL_LIMIT = 20;

    public function handle(CampaignService $campaigns, MessageSender $sender, MessageReconciler $reconciler): int
    {
        Cache::forever(HealthService::SCHEDULER_KEY, now()->timestamp);

        $this->guarded(fn () => $this->launchDueCampaigns($campaigns));
        $this->guarded(fn () => $this->recoverMessages($sender));
        $this->guarded(fn () => $this->restartStalledCampaigns($campaigns));
        $this->guarded(fn () => $this->pollDeliveryStatuses($reconciler));
        $this->guarded(fn () => $this->refreshStatistics());

        return self::SUCCESS;
    }

    private function launchDueCampaigns(CampaignService $campaigns): void
    {
        Campaign::query()->where('status', CampaignStatus::Scheduled)->where('scheduled_at', '<=', now())->get()
            ->each(fn (Campaign $campaign) => $this->guarded(fn () => $campaigns->launchScheduled($campaign)));
    }

    private function recoverMessages(MessageSender $sender): void
    {
        // Claimed long ago without an answer: the worker died, so the outcome is unknown.
        CampaignMessage::query()->where('status', MessageStatus::Processing)->where('last_attempt_at', '<', now()->subMinutes(5))->limit(200)->get()
            ->each(fn (CampaignMessage $message) => $sender->markUncertain($message, 'The worker stopped while this message was being sent.'));

        // Queued but never picked up: the job was lost or no worker ran. Nothing was submitted yet.
        CampaignMessage::query()->where('status', MessageStatus::Queued)->where('next_attempt_at', '<', now()->subMinutes(15))->update(['status' => MessageStatus::Pending, 'next_attempt_at' => null]);

        CampaignMessage::query()->where('status', MessageStatus::Uncertain)->where('next_attempt_at', '<', now()->subMinutes(10))->limit(200)->get()
            ->each(function (CampaignMessage $message): void {
                $message->update(['next_attempt_at' => now()]);
                ReconcileMessage::dispatch($message->id);
            });
    }

    private function restartStalledCampaigns(CampaignService $campaigns): void
    {
        Campaign::query()->where('status', CampaignStatus::Processing)->get()->each(function (Campaign $campaign) use ($campaigns): void {
            if (! $campaign->prepared_at) {
                if ($campaign->last_activity_at?->isBefore(now()->subMinutes(10))) {
                    $campaign->update(['last_activity_at' => now()]);
                    PrepareCampaignRecipients::dispatch($campaign->id);
                }

                return;
            }

            $due = Cache::get("campaign-pump:{$campaign->id}")['due'] ?? 0;
            if ($due < now()->subMinutes(5)->timestamp) {
                $campaigns->pump($campaign);
            }
        });
    }

    /** Webhooks are the main source; this covers missed events and installations without a public URL. */
    private function pollDeliveryStatuses(MessageReconciler $reconciler): void
    {
        $messages = CampaignMessage::query()->with('instance.connector')
            ->whereIn('status', [MessageStatus::Accepted, MessageStatus::Sent, MessageStatus::Delivered])
            ->whereNotNull('provider_message_id')
            ->whereBetween('accepted_at', [now()->subDay(), now()->subMinute()])
            ->where('check_count', '<', 10)
            ->where(fn ($query) => $query->whereNull('last_checked_at')->orWhere('last_checked_at', '<', now()->subMinutes(10)))
            ->orderByRaw("CASE WHEN status = 'delivered' THEN 1 ELSE 0 END")
            ->orderBy('last_checked_at')->orderBy('id')->limit(self::STATUS_POLL_LIMIT)->get();

        foreach ($messages as $message) {
            try {
                $reconciler->refresh($message);
            } catch (ProviderException) {
                // Logged by the API client. Stop here instead of hammering a struggling provider.
                return;
            }
        }
    }

    private function refreshStatistics(): void
    {
        CampaignMessage::query()->where('updated_at', '>=', now()->subMinutes(2))->distinct()->pluck('campaign_id')
            ->each(fn (int $id) => RefreshCampaignStatistics::dispatch($id));
    }

    /** One broken step must not keep the others from running. */
    private function guarded(callable $step): void
    {
        try {
            $step();
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
