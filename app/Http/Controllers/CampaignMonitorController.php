<?php

namespace App\Http\Controllers;

use App\Enums\CampaignStatus;
use App\Enums\ErrorCategory;
use App\Enums\MessageStatus;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\CampaignMessage;
use App\Services\AudienceEvaluator;
use App\Services\CampaignStatisticsService;
use App\Services\SettingsService;
use App\Support\DataTable;
use App\Support\Format;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;

class CampaignMonitorController extends Controller
{
    private const GROUPS = [
        'waiting' => ['pending', 'processing', 'uncertain', 'accepted'],
        'queued' => ['queued'],
        'sent_plus' => ['sent', 'delivered', 'read'],
        'delivered_plus' => ['delivered', 'read'],
        'read' => ['read'],
        'unsent' => ['failed', 'rejected', 'cancelled'],
    ];

    public function live(Request $request, Campaign $campaign, CampaignStatisticsService $statistics, SettingsService $settings): JsonResponse
    {
        Gate::authorize('viewCampaign', $campaign);

        // Many open monitors must not multiply the counting queries.
        $fresh = Cache::add("campaign-live:{$campaign->id}", true, 3);
        $statistic = $fresh || ! $campaign->statistics ? $statistics->refresh($campaign) : $campaign->statistics;
        $isActive = in_array($campaign->status, [CampaignStatus::Processing, CampaignStatus::Scheduled, CampaignStatus::Paused], true)
            || $campaign->completed_at?->isAfter(now()->subHours(6));
        $nextRetry = $campaign->messages()->whereIn('status', [MessageStatus::Pending, MessageStatus::Queued])
            ->where('error_code', ErrorCategory::RateLimit)->whereNotNull('next_attempt_at')->min('next_attempt_at');
        $nextRetry = $nextRetry ? \Illuminate\Support\Carbon::parse($nextRetry) : null;

        $groups = array_map(fn ($statuses) => array_sum($statistic->only($statuses)), self::GROUPS);
        $groups['all'] = $groups['waiting'] + $groups['queued'] + $groups['sent_plus'] + $groups['unsent'];

        return response()->json(['data' => [
            'groups' => $groups,
            'status' => $campaign->status->value,
            'status_reason' => $campaign->status_reason,
            'is_preparing' => $campaign->status === CampaignStatus::Processing && ! $campaign->prepared_at,
            'counts' => $statistic->only(['total', 'eligible', 'excluded', 'pending', 'queued', 'processing', 'accepted', 'sent', 'delivered', 'read', 'failed', 'rejected', 'cancelled', 'uncertain']),
            'funnel' => CampaignStatisticsService::funnel($statistic),
            'progress' => $statistics->progress($campaign, $statistic),
            'started' => Format::dateTime($campaign->started_at),
            'completed' => Format::dateTime($campaign->completed_at),
            'last_activity' => $campaign->last_activity_at?->diffForHumans(),
            'next_retry' => $nextRetry?->format('d M, Y h:i:s A'),
            'next_retry_iso' => $nextRetry?->toIso8601String(),
            'retry_in' => $nextRetry?->isFuture() ? $nextRetry->diffForHumans() : null,
            'actions' => CampaignController::actions($campaign, $request->user()),
            'poll_seconds' => $isActive ? max(2, (int) $settings->get('monitor_poll_seconds')) : ($groups['sent_plus'] > $groups['read'] ? 60 : null),
        ]]);
    }

    public function messages(Request $request, Campaign $campaign): JsonResponse
    {
        Gate::authorize('viewCampaign', $campaign);
        $filter = (string) $request->input('status');
        $query = CampaignMessage::query()->where('campaign_id', $campaign->id);
        if (isset(self::GROUPS[$filter])) {
            $query->whereIn('status', self::GROUPS[$filter]);
        } elseif ($status = MessageStatus::tryFrom($filter)) {
            $query->where('status', $status);
        }

        $canCheck = $filter === 'unsent' && $request->user()->can('retryCampaign', $campaign);

        return DataTable::respond($request, $query, ['recipient_name', 'provider_message_id'], MessageLogController::SORTABLE, fn (CampaignMessage $message) => [
            ...MessageLogController::present($message),
            'can_check' => $canCheck && $message->status === MessageStatus::Failed && filled($message->provider_message_id),
            'missing_provider_id' => $canCheck && in_array($message->status, [MessageStatus::Failed, MessageStatus::Rejected], true) && blank($message->provider_message_id),
        ]);
    }

    public function excluded(Request $request, Campaign $campaign): JsonResponse
    {
        Gate::authorize('viewCampaign', $campaign);
        $query = CampaignContact::query()->where('campaign_id', $campaign->id)->where('is_eligible', false);

        return DataTable::respond($request, $query, ['name'], ['name' => 'name', 'reason' => 'exclusion_reason'], fn (CampaignContact $contact) => [
            'name' => $contact->name,
            'phone' => Format::phone($contact->phone),
            'reason' => AudienceEvaluator::REASONS[$contact->exclusion_reason] ?? $contact->exclusion_reason,
            'detail' => $contact->exclusion_detail,
        ]);
    }
}
