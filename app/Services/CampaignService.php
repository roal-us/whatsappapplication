<?php

namespace App\Services;

use App\Enums\CampaignStatus;
use App\Enums\ErrorCategory;
use App\Enums\MessageStatus;
use App\Events\CampaignStatusChanged;
use App\Jobs\DispatchCampaignMessages;
use App\Jobs\PrepareCampaignRecipients;
use App\Models\Campaign;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Owns every campaign status transition. */
class CampaignService
{
    public function __construct(private AudienceEvaluator $audience, private SendingPolicy $policy, private CampaignStatisticsService $statistics) {}

    /** @return array{errors: list<string>, audience: array<string, mixed>} */
    public function check(Campaign $campaign): array
    {
        $campaign->loadMissing(['connector', 'instance', 'pool', 'template']);
        $errors = [];

        if (! $campaign->connector || $campaign->connector->trashed() || ! $campaign->connector->is_active) {
            $errors[] = 'Select an active connector.';
        }
        if (! $campaign->instance || $campaign->instance->trashed() || $campaign->instance->connector_id !== $campaign->connector_id) {
            $errors[] = 'Select a WhatsApp instance that belongs to the connector.';
        } elseif (! $campaign->instance->status->isConnected()) {
            $errors[] = 'The WhatsApp instance is not connected.';
        }
        if (! $campaign->pool || $campaign->pool->trashed()) {
            $errors[] = 'Select a contact pool.';
        }
        if (! $campaign->template || $campaign->template->trashed() || ! $campaign->template->is_active) {
            $errors[] = 'Select an active message template.';
        }
        if ($campaign->scheduled_at?->isPast()) {
            $errors[] = 'The scheduled time has passed. Choose a later time or clear the schedule.';
        }

        $audience = $this->audience->evaluate($campaign);

        if ($audience['total'] === 0) {
            $errors[] = 'The selected contact list is empty. Add or import contacts first.';
        } elseif ($audience['eligible'] === 0) {
            $reason = collect($audience['reasons'])->filter()->sortDesc()->keys()->first();
            $errors[] = match ($reason) {
                'unsubscribed', 'opted_out' => 'Everyone in this list has unsubscribed or opted out.',
                'no_consent' => 'This older campaign requires marketing consent. Save it again to use the simplified standard-message flow.',
                'missing_variables' => 'The message template needs contact information that is missing from every contact.',
                default => 'No contact in the selected list can receive this campaign.',
            };
        }
        if ($audience['reasons']['missing_variables'] > 0 && ! $campaign->exclude_missing) {
            $errors[] = "{$audience['reasons']['missing_variables']} contact(s) miss template data. Correct the data or choose to exclude them.";
        }

        return ['errors' => $errors, 'audience' => $audience];
    }

    public function validate(Campaign $campaign, User $user): array
    {
        $this->ensure($campaign->status->isEditable(), 'Only draft campaigns can be validated.');
        $result = $this->check($campaign);
        $target = $result['errors'] === [] ? CampaignStatus::Validated : CampaignStatus::Draft;

        if ($campaign->status !== $target) {
            $this->transition($campaign, [CampaignStatus::Draft, CampaignStatus::Validated], $target, ['validated_at' => $target === CampaignStatus::Validated ? now() : null], user: $user);
        }

        return $result;
    }

    /** Start now, or arm the schedule. Everything is checked again because data may have changed since validation. */
    public function start(Campaign $campaign, User $user): Campaign
    {
        $this->ensure($campaign->status->isEditable(), 'This campaign was already started.');
        $errors = $this->check($campaign)['errors'];
        $this->ensure($errors === [], implode(' ', $errors));

        $snapshot = ['body_snapshot' => $campaign->template->body, 'media_url_snapshot' => $campaign->template->media_url, 'started_by' => $user->id, 'status_reason' => null];

        if ($campaign->scheduled_at) {
            return $this->transition($campaign, [CampaignStatus::Draft, CampaignStatus::Validated], CampaignStatus::Scheduled, $snapshot, user: $user);
        }

        $this->transition($campaign, [CampaignStatus::Draft, CampaignStatus::Validated], CampaignStatus::Processing, [...$snapshot, 'started_at' => now(), 'last_activity_at' => now()], user: $user);
        PrepareCampaignRecipients::dispatch($campaign->id);

        return $campaign;
    }

    /** Called by the scheduler when a scheduled campaign is due. */
    public function launchScheduled(Campaign $campaign): void
    {
        $campaign->scheduled_at = null;
        $errors = $this->check($campaign)['errors'];
        $campaign->refresh();

        if ($errors !== []) {
            $this->transition($campaign, [CampaignStatus::Scheduled], CampaignStatus::Failed, ['status_reason' => Str::limit(implode(' ', $errors), 450)], implode(' ', $errors));

            return;
        }

        $this->transition($campaign, [CampaignStatus::Scheduled], CampaignStatus::Processing, ['started_at' => now(), 'last_activity_at' => now()]);
        PrepareCampaignRecipients::dispatch($campaign->id);
    }

    public function pause(Campaign $campaign, string $reason, ?User $user = null): Campaign
    {
        $this->ensure($campaign->status->canPause(), 'This campaign cannot be paused.');
        $this->transition($campaign, [CampaignStatus::Processing, CampaignStatus::Scheduled], CampaignStatus::Paused, ['status_reason' => Str::limit($reason, 450)], $reason, $user);

        // Claimed sends finish and get reconciled; everything that has not been submitted goes back to waiting.
        $campaign->messages()->where('status', MessageStatus::Queued)->update(['status' => MessageStatus::Pending, 'next_attempt_at' => null]);
        $this->statistics->refresh($campaign);

        return $campaign;
    }

    public function resume(Campaign $campaign, User $user): Campaign
    {
        $this->ensure($campaign->status === CampaignStatus::Paused, 'Only a paused campaign can be resumed.');
        $this->ensure((bool) $campaign->instance?->status->isConnected(), 'Reconnect the WhatsApp instance before resuming.');

        if (! $campaign->started_at && $campaign->scheduled_at?->isFuture()) {
            return $this->transition($campaign, [CampaignStatus::Paused], CampaignStatus::Scheduled, ['status_reason' => null], user: $user);
        }

        $this->transition($campaign, [CampaignStatus::Paused], CampaignStatus::Processing, ['status_reason' => null, 'consecutive_failures' => 0, 'started_at' => $campaign->started_at ?? now(), 'last_activity_at' => now()], user: $user);
        $campaign->prepared_at ? $this->pump($campaign) : PrepareCampaignRecipients::dispatch($campaign->id);

        return $campaign;
    }

    public function cancel(Campaign $campaign, User $user): Campaign
    {
        $this->ensure($campaign->status->canCancel(), 'This campaign cannot be cancelled.');
        $this->transition($campaign, [CampaignStatus::Scheduled, CampaignStatus::Processing, CampaignStatus::Paused], CampaignStatus::Cancelled, ['completed_at' => now()], "Cancelled by {$user->name}.", $user);
        $campaign->messages()->whereIn('status', [MessageStatus::Pending, MessageStatus::Queued])->update(['status' => MessageStatus::Cancelled, 'next_attempt_at' => null]);
        $this->statistics->refresh($campaign);

        return $campaign;
    }

    /** Requeue failures where the provider confirmed nothing was sent. Uncertain outcomes are never included. */
    public function retryFailed(Campaign $campaign, User $user, ?int $messageId = null): int
    {
        $this->ensure($campaign->status->canRetry(), 'Failed messages of this campaign cannot be retried.');
        $isFinished = in_array($campaign->status, [CampaignStatus::Completed, CampaignStatus::Failed], true);
        $this->ensure(! $isFinished || $campaign->instance?->status->isConnected(), 'Reconnect the WhatsApp instance before retrying.');

        $count = DB::transaction(fn () => $campaign->messages()
            ->where('status', MessageStatus::Failed)
            ->whereIn('error_code', ErrorCategory::manuallyRetryable())
            ->when($messageId, fn ($query) => $query->whereKey($messageId))
            ->update([
                'status' => MessageStatus::Pending, 'attempt_count' => 0, 'check_count' => 0, 'next_attempt_at' => null, 'error_code' => null, 'error_message' => null,
                'provider_message_id' => null, 'provider_message_key' => null, 'accepted_at' => null,
            ]));

        $this->ensure($count > 0, 'There are no failed messages that can safely be retried.');

        if ($isFinished) {
            $this->transition($campaign, [$campaign->status], CampaignStatus::Processing, ['completed_at' => null, 'consecutive_failures' => 0, 'status_reason' => null, 'last_activity_at' => now()], "Retrying {$count} failed message(s).", $user);
        }
        if ($campaign->status === CampaignStatus::Processing) {
            $this->pump($campaign);
        }
        $this->statistics->refresh($campaign);

        return $count;
    }

    public function completeIfFinished(Campaign $campaign): bool
    {
        if ($campaign->messages()->whereIn('status', MessageStatus::open())->exists()) {
            return false;
        }

        $reached = $campaign->messages()->whereIn('status', [MessageStatus::Accepted, MessageStatus::Sent, MessageStatus::Delivered, MessageStatus::Read])->exists();
        $reason = $reached ? null : 'No message was accepted by the provider.';
        $this->transition($campaign, [CampaignStatus::Processing], $reached ? CampaignStatus::Completed : CampaignStatus::Failed, ['completed_at' => now(), 'status_reason' => $reason], $reason);
        $this->statistics->refresh($campaign);

        return true;
    }

    /**
     * Schedule the next dispatch round. Only the job holding the newest token continues the chain,
     * so pausing, resuming and recovery can never leave two chains running for one campaign.
     */
    public function pump(Campaign $campaign, int $delay = 0): void
    {
        $token = Str::random(16);
        Cache::put("campaign-pump:{$campaign->id}", ['token' => $token, 'due' => now()->addSeconds($delay)->timestamp], now()->addDay());
        DispatchCampaignMessages::dispatch($campaign->id, $token)->delay($delay);
    }

    /**
     * Compare-and-set on the status column: when two requests race, exactly one wins.
     *
     * @param  list<CampaignStatus>  $from
     * @param  array<string, mixed>  $attributes
     */
    private function transition(Campaign $campaign, array $from, CampaignStatus $to, array $attributes = [], ?string $reason = null, ?User $user = null): Campaign
    {
        $previous = $campaign->status;
        $updated = Campaign::query()->whereKey($campaign->id)->whereIn('status', $from)->update(['status' => $to, ...$attributes]);
        $this->ensure($updated === 1, 'The campaign changed in the meantime. Refresh the page and try again.');
        $campaign->refresh();
        CampaignStatusChanged::dispatch($campaign, $previous, $to, $reason, $user);

        return $campaign;
    }

    private function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['campaign' => $message]);
        }
    }
}
