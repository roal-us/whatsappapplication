<?php

namespace App\Http\Controllers;

use App\Enums\ErrorCategory;
use App\Enums\MessageStatus;
use App\Models\ApiRequestLog;
use App\Models\Campaign;
use App\Models\CampaignMessage;
use App\Support\DataTable;
use App\Support\Format;
use App\Support\OpaqueId;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class MessageLogController extends Controller
{
    public const SORTABLE = ['name' => 'recipient_name', 'status' => 'status', 'attempts' => 'attempt_count', 'last_attempt' => 'last_attempt_at', 'updated' => 'updated_at'];

    public function index(Request $request): View|JsonResponse
    {
        $visible = Campaign::query()->visibleTo($request->user());

        if (! $request->expectsJson()) {
            return view('messages.index', ['statuses' => MessageStatus::cases(), 'campaigns' => $visible->whereNotNull('started_at')->latest('id')->limit(200)->get(['id', 'name'])]);
        }

        $campaignId = OpaqueId::decodeOrLegacy($request->input('campaign_id'), 'campaigns');
        $query = CampaignMessage::query()->with('campaign:id,name,deleted_at')->whereIn('campaign_id', $visible->select('campaigns.id'))
            ->when(MessageStatus::tryFrom((string) $request->input('status')), fn ($query, $status) => $query->where('status', $status))
            ->when($campaignId, fn ($query, $id) => $query->where('campaign_id', $id));

        return DataTable::respond($request, $query, ['recipient_name', 'provider_message_id', 'error_message'], self::SORTABLE, fn (CampaignMessage $message) => [...self::present($message), 'campaign' => $message->campaign->name]);
    }

    public function show(CampaignMessage $message): JsonResponse
    {
        Gate::authorize('viewCampaign', $message->campaign);

        return response()->json(['data' => [
            ...self::present($message),
            'campaign' => $message->campaign->name,
            'uuid' => $message->uuid,
            'body' => $message->rendered_message,
            'media_url' => $message->media_url,
            'http_status' => $message->http_status,
            'provider_status' => $message->provider_status,
            'timeline' => array_filter([
                'Created' => Format::dateTime($message->created_at), 'Last attempt' => Format::dateTime($message->last_attempt_at), 'Next automatic attempt' => Format::dateTime($message->next_attempt_at), 'Accepted by API' => Format::dateTime($message->accepted_at),
                'Sent' => Format::dateTime($message->sent_at), 'Delivered' => Format::dateTime($message->delivered_at), 'Read' => Format::dateTime($message->read_at), 'Last updated' => Format::dateTime($message->updated_at),
            ]),
            'requests' => ApiRequestLog::query()->where('campaign_message_id', $message->id)->latest('id')->limit(10)->get()->map(fn (ApiRequestLog $log) => ['at' => Format::dateTime($log->created_at), 'http_status' => $log->http_status, 'outcome' => $log->outcome, 'message' => $log->message, 'duration_ms' => $log->duration_ms]),
        ]]);
    }

    /** @return array<string, mixed> */
    public static function present(CampaignMessage $message): array
    {
        $category = ErrorCategory::tryFrom((string) $message->error_code);

        return [
            'id' => $message->id,
            'route_id' => $message->getRouteKey(),
            'name' => $message->recipient_name,
            'phone' => Format::phone($message->recipient_number),
            'preview' => str($message->rendered_message)->squish()->limit(60)->toString(),
            'status' => $message->status->value,
            'provider_message_id' => $message->provider_message_key,
            'error' => $category?->label(),
            'error_message' => $message->error_message,
            'attempts' => $message->attempt_count,
            'last_attempt' => Format::dateTime($message->last_attempt_at),
            'next_attempt' => Format::dateTime($message->next_attempt_at),
            'retry_in' => $message->next_attempt_at?->isFuture() ? $message->next_attempt_at->diffForHumans() : null,
            'updated' => Format::dateTime($message->updated_at),
            'retryable' => $message->status === MessageStatus::Failed && in_array($message->error_code, ErrorCategory::manuallyRetryable(), true),
        ];
    }
}
