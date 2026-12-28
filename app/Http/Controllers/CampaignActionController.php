<?php

namespace App\Http\Controllers;

use App\Models\Campaign;
use App\Models\CampaignMessage;
use App\Enums\MessageStatus;
use App\Exceptions\ProviderException;
use App\Services\MessageReconciler;
use Illuminate\Support\Facades\Cache;
use App\Services\CampaignService;
use App\Services\InstanceService;
use App\Services\SendingPolicy;
use App\Support\Format;
use App\Support\OpaqueId;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CampaignActionController extends Controller
{
    public function __construct(private CampaignService $campaigns) {}

    public function validateCampaign(Request $request, Campaign $campaign): JsonResponse
    {
        Gate::authorize('updateCampaign', $campaign);
        $result = $this->campaigns->validate($campaign, $request->user());

        return response()->json([
            'success' => $result['errors'] === [],
            'message' => $result['errors'] === [] ? 'The campaign is ready to start.' : 'The campaign is not ready yet.',
            'data' => ['errors' => $result['errors'], 'audience' => CampaignController::presentAudience($result['audience'])],
        ]);
    }

    /** Figures for the start confirmation, calculated from current data. */
    public function summary(Campaign $campaign, InstanceService $instances, SendingPolicy $policy): JsonResponse
    {
        Gate::authorize('startCampaign', $campaign);
        if ($campaign->instance && ! $campaign->instance->trashed()) {
            $instances->sync($campaign->instance);
        }
        $result = $this->campaigns->check($campaign);
        $interval = $campaign->instance ? $policy->interval($campaign, $campaign->instance) : 0;
        [$start, $end] = $policy->window($campaign);

        return response()->json(['data' => [
            'errors' => $result['errors'],
            'name' => $campaign->name,
            'connector' => $campaign->connector?->name,
            'instance' => $campaign->instance?->name,
            'pool' => $campaign->pool?->name,
            'template' => $campaign->template?->name,
            'audience' => CampaignController::presentAudience($result['audience']),
            'scheduled' => Format::dateTime($campaign->scheduled_at),
            'interval' => $interval,
            'duration' => $result['audience']['eligible'] > 0 ? now()->addSeconds($interval * $result['audience']['eligible'])->diffForHumans(['parts' => 2, 'syntax' => true]) : null,
            'window' => $start && $end ? "{$start} – {$end}" : 'All day',
        ]]);
    }

    public function start(Request $request, Campaign $campaign, InstanceService $instances): JsonResponse
    {
        Gate::authorize('startCampaign', $campaign);
        $request->validate(['confirmed' => ['required', 'accepted']]);
        if ($campaign->instance && ! $campaign->instance->trashed()) {
            $instances->sync($campaign->instance);
        }
        $this->campaigns->start($campaign, $request->user());

        return $this->success($campaign->status->value === 'scheduled' ? 'Campaign scheduled.' : 'Campaign started.', ['status' => $campaign->status->value]);
    }

    public function pause(Request $request, Campaign $campaign): JsonResponse
    {
        Gate::authorize('pauseCampaign', $campaign);
        $this->campaigns->pause($campaign, "Paused by {$request->user()->name}.", $request->user());

        return $this->success('Campaign paused. Messages already submitted are still tracked.');
    }

    public function resume(Request $request, Campaign $campaign): JsonResponse
    {
        Gate::authorize('resumeCampaign', $campaign);
        $this->campaigns->resume($campaign, $request->user());

        return $this->success('Campaign resumed.');
    }

    public function cancel(Request $request, Campaign $campaign): JsonResponse
    {
        Gate::authorize('cancelCampaign', $campaign);
        $this->campaigns->cancel($campaign, $request->user());

        return $this->success('Campaign cancelled. Message history was kept.');
    }

    public function recheck(Campaign $campaign, CampaignMessage $message, MessageReconciler $reconciler): JsonResponse
    {
        Gate::authorize('retryCampaign', $campaign);
        abort_unless($message->campaign_id == $campaign->id, 404);
        abort_unless($message->status === MessageStatus::Failed, 409, 'Only failed messages can be checked.');
        abort_unless($message->provider_message_id, 422, 'No WaAPI message ID is available for this attempt.');
        abort_unless($message->instance?->connector, 422, 'The original WhatsApp connection is unavailable.');
        abort_unless(Cache::add("waapi-recheck:{$message->id}", true, 30), 429, 'Please wait 30 seconds between checks.');

        try {
            $result = $reconciler->recheckFailed($message);
        } catch (ProviderException $error) {
            abort(502, 'WaAPI lookup failed ('.$error->category->label().'). The original error was kept.');
        }

        Cache::forget("campaign-live:{$campaign->id}");

        return $this->success($result);
    }

    public function retry(Request $request, Campaign $campaign): JsonResponse
    {
        Gate::authorize('retryCampaign', $campaign);
        $data = $request->validate(['message_id' => ['sometimes', 'required']]);
        $messageId = isset($data['message_id']) ? OpaqueId::decodeOrLegacy($data['message_id'], 'campaign_messages') : null;
        abort_if(isset($data['message_id']) && ! $messageId, 404);
        $count = $this->campaigns->retryFailed($campaign, $request->user(), $messageId);

        return $this->success("{$count} message(s) queued again.");
    }
}
