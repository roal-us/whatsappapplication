<?php

namespace App\Jobs;

use App\Enums\CampaignStatus;
use App\Enums\MessageStatus;
use App\Models\Campaign;
use App\Models\WhatsappInstance;
use App\Services\CampaignService;
use App\Services\CampaignStatisticsService;
use App\Services\SendingPolicy;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Hands a small batch of messages to the send queue, each with its own time slot, then schedules the next round. */
class DispatchCampaignMessages implements ShouldQueue
{
    use Queueable;

    private const MAX_WAIT = 300;

    public int $tries = 3;

    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [5, 15];

    public function __construct(public int $campaignId, public string $token)
    {
        $this->onQueue('campaign-dispatch');
    }

    public function handle(CampaignService $campaigns, SendingPolicy $policy, CampaignStatisticsService $statistics): void
    {
        $campaign = Campaign::with('instance')->find($this->campaignId);

        if (! $campaign || $campaign->status !== CampaignStatus::Processing || ! $campaign->prepared_at || (Cache::get("campaign-pump:{$this->campaignId}")['token'] ?? null) !== $this->token) {
            return;
        }
        if ($campaigns->completeIfFinished($campaign)) {
            return;
        }
        if ($closedFor = $policy->secondsUntilWindow($campaign)) {
            $campaigns->pump($campaign, min(self::MAX_WAIT, $closedFor));

            return;
        }

        $slots = $this->reserve($campaign, $policy);
        foreach ($slots as $messageId => $at) {
            SendWhatsAppMessage::dispatch($messageId)->onQueue($policy->queue($campaign))->delay($at);
        }

        $statistics->refresh($campaign);
        $campaigns->pump($campaign, $this->nextRound($campaign, $slots));
    }

    /**
     * Slots are reserved on the instance row, so campaigns sharing one number also share its pace.
     *
     * @return array<int, Carbon>
     */
    private function reserve(Campaign $campaign, SendingPolicy $policy): array
    {
        return DB::transaction(function () use ($campaign, $policy): array {
            $instance = WhatsappInstance::query()->lockForUpdate()->findOrFail($campaign->whatsapp_instance_id);
            $room = $policy->batchSize($campaign) - $campaign->messages()->where('status', MessageStatus::Queued)->count();

            if ($room <= 0) {
                return [];
            }

            $ids = $campaign->messages()->where('status', MessageStatus::Pending)
                ->where(fn ($query) => $query->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()))
                ->orderBy('id')->limit($room)->pluck('id');
            $interval = $policy->interval($campaign, $instance);
            $at = collect([now(), $instance->next_send_at, $instance->throttled_until])->filter()->max()->copy();
            $slots = [];

            foreach ($ids as $id) {
                $slots[$id] = $at->copy();
                $campaign->messages()->whereKey($id)->update(['status' => MessageStatus::Queued, 'next_attempt_at' => $at]);
                $at->addSeconds($interval);
            }
            if ($slots !== []) {
                $instance->update(['next_send_at' => $at]);
            }

            return $slots;
        });
    }

    /** @param array<int, Carbon> $slots */
    private function nextRound(Campaign $campaign, array $slots): int
    {
        $next = $slots !== [] ? end($slots) : $campaign->messages()->whereIn('status', [MessageStatus::Pending, MessageStatus::Queued, MessageStatus::Uncertain])->min('next_attempt_at');
        $seconds = $next ? (int) ceil(now()->diffInSeconds($next, false)) : 0;

        return min(self::MAX_WAIT, max(5, $seconds));
    }
}
