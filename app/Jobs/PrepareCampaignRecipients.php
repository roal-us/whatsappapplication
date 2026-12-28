<?php

namespace App\Jobs;

use App\Enums\CampaignStatus;
use App\Enums\MessageStatus;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\CampaignMessage;
use App\Services\AudienceEvaluator;
use App\Services\CampaignService;
use App\Services\CampaignStatisticsService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Freezes the recipient list: one row per contact and one message per eligible recipient. Safe to run again. */
class PrepareCampaignRecipients implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 300;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public function __construct(public int $campaignId)
    {
        $this->onQueue('campaign-dispatch');
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping((string) $this->campaignId))->dontRelease()->expireAfter(330)];
    }

    public function handle(AudienceEvaluator $audience, CampaignService $campaigns, CampaignStatisticsService $statistics): void
    {
        $campaign = Campaign::find($this->campaignId);

        if (! $campaign || $campaign->status !== CampaignStatus::Processing || $campaign->prepared_at) {
            return;
        }

        $audience->evaluate($campaign, function (Collection $results) use ($campaign): void {
            DB::transaction(function () use ($results, $campaign): void {
                $now = now();
                CampaignContact::query()->insertOrIgnore($results->map(fn (array $result) => [
                    'campaign_id' => $campaign->id, 'contact_id' => $result['contact']->id, 'phone' => $result['contact']->phone, 'name' => $result['contact']->name,
                    'is_eligible' => $result['reason'] === null, 'exclusion_reason' => $result['reason'], 'exclusion_detail' => $result['detail'] ? Str::limit($result['detail'], 250) : null, 'created_at' => $now,
                ])->all());

                foreach ($results->whereNull('reason')->chunk(250) as $eligible) {
                    CampaignMessage::query()->insertOrIgnore($eligible->map(fn (array $result) => [
                        'uuid' => (string) Str::uuid(), 'campaign_id' => $campaign->id, 'contact_id' => $result['contact']->id, 'connector_id' => $campaign->connector_id, 'whatsapp_instance_id' => $campaign->whatsapp_instance_id,
                        'recipient_number' => $result['contact']->phone, 'recipient_name' => $result['contact']->name, 'rendered_message' => $result['text'], 'media_url' => $campaign->media_url_snapshot,
                        'status' => MessageStatus::Pending->value, 'created_at' => $now, 'updated_at' => $now,
                    ])->values()->all());
                }
            });
        });

        $campaign->update(['prepared_at' => now()]);
        $statistics->refresh($campaign);
        $campaigns->pump($campaign);
    }
}
