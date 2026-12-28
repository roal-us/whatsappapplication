<?php

namespace App\Services;

use App\Enums\CampaignStatus;
use App\Models\Campaign;
use App\Models\CampaignMessage;
use App\Models\CampaignStatistic;
use App\Support\Format;

class CampaignStatisticsService
{
    private const ALERT_MINIMUM = 20;

    public function __construct(private AlertService $alerts, private SettingsService $settings) {}

    /**
     * Counts are stored per current status, so they add up to the number of messages.
     * Use funnel() for "at least sent / delivered / read" figures.
     */
    public function refresh(Campaign $campaign): CampaignStatistic
    {
        $counts = $campaign->messages()->toBase()->selectRaw('status, count(*) as aggregate')->groupBy('status')->pluck('aggregate', 'status');
        $recipients = $campaign->recipients()->toBase()->selectRaw('is_eligible, count(*) as aggregate')->groupBy('is_eligible')->pluck('aggregate', 'is_eligible');
        $eligible = (int) ($recipients[1] ?? 0);
        $excluded = (int) ($recipients[0] ?? 0);

        $values = ['total' => $eligible + $excluded, 'eligible' => $eligible, 'excluded' => $excluded];
        foreach (['pending', 'queued', 'processing', 'accepted', 'sent', 'delivered', 'read', 'failed', 'rejected', 'cancelled', 'uncertain'] as $status) {
            $values[$status] = (int) ($counts[$status] ?? 0);
        }

        $statistic = CampaignStatistic::updateOrCreate(['campaign_id' => $campaign->id], $values);
        $this->checkFailureRate($campaign, $statistic);

        return $statistic;
    }

    /**
     * API acceptance, sending, delivery and reading are separate steps: a read message was also delivered,
     * but an accepted message is never reported as delivered.
     *
     * @return array{accepted: int, sent: int, delivered: int, read: int}
     */
    public static function funnel(object|array|null $counts): array
    {
        $counts = is_array($counts) ? $counts : ($counts instanceof CampaignStatistic ? $counts->getAttributes() : (array) $counts);
        $read = (int) ($counts['read'] ?? 0);
        $delivered = $read + (int) ($counts['delivered'] ?? 0);
        $sent = $delivered + (int) ($counts['sent'] ?? 0);

        return ['accepted' => $sent + (int) ($counts['accepted'] ?? 0), 'sent' => $sent, 'delivered' => $delivered, 'read' => $read];
    }

    /** @return array{percent: float, remaining: int, eta: string|null} */
    public function progress(Campaign $campaign, CampaignStatistic $statistic): array
    {
        $open = $statistic->pending + $statistic->queued + $statistic->processing + $statistic->uncertain;
        $done = max(0, $statistic->eligible - $open);
        $eta = null;

        // Only estimate from observed throughput, and only while the campaign is really sending.
        if ($campaign->status === CampaignStatus::Processing && $open > 0) {
            $recent = CampaignMessage::query()->where('campaign_id', $campaign->id)->where('accepted_at', '>=', now()->subMinutes(10))->count();
            if ($recent >= 10) {
                $minutes = min(10, max(1, $campaign->started_at->diffInMinutes(now(), true)));
                $eta = now()->addMinutes((int) ceil($open / ($recent / $minutes)))->diffForHumans(['parts' => 2, 'syntax' => true]);
            }
        }

        return ['percent' => Format::percent($done, $statistic->eligible), 'remaining' => $open, 'eta' => $eta];
    }

    private function checkFailureRate(Campaign $campaign, CampaignStatistic $statistic): void
    {
        $failed = $statistic->failed + $statistic->rejected;
        $finished = $failed + self::funnel($statistic)['accepted'];
        $rate = Format::percent($failed, $finished);

        if ($campaign->status === CampaignStatus::Processing && $finished >= self::ALERT_MINIMUM && $rate >= (int) $this->settings->get('failure_rate_threshold')) {
            $this->alerts->raise('high_failure_rate', "failure-rate:{$campaign->id}", "High failure rate: {$campaign->name}", "{$rate}% of the processed messages failed or were rejected.", 'critical', route('campaigns.show', $campaign), 'manage settings', $campaign->creator);
        }
    }
}
