<?php

namespace App\Services;

use App\Enums\CampaignStatus;
use App\Enums\ErrorCategory;
use App\Enums\MessageStatus;
use App\Exceptions\ProviderException;
use App\Jobs\ReconcileMessage;
use App\Jobs\SyncInstanceStatus;
use App\Models\Campaign;
use App\Models\CampaignMessage;
use App\Models\ContactSuppression;
use App\Models\WhatsappInstance;
use App\Services\WhatsApp\ProviderManager;
use App\Support\Format;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Submits one message. The database row decides what happens, not the queue: a message can only be sent
 * by the worker that moves it from "queued" to "processing", so duplicate jobs are harmless.
 */
class MessageSender
{
    /** Longest pause worth waiting for inside a worker; anything longer is put back for a later round. */
    private const MAX_INLINE_WAIT = 5;

    private const LOCK_SECONDS = 120;

    public function __construct(
        private ProviderManager $providers,
        private SendingPolicy $policy,
        private MessageStatusService $statuses,
        private CampaignService $campaigns,
        private AudienceEvaluator $audience,
        private AlertService $alerts,
        private SettingsService $settings,
    ) {}

    public function send(int $messageId): void
    {
        $message = CampaignMessage::with(['campaign', 'contact', 'instance.connector'])->find($messageId);

        if (! $message || $message->status !== MessageStatus::Queued) {
            return;
        }
        if ($message->campaign->status !== CampaignStatus::Processing) {
            $this->putBack($message);

            return;
        }
        if (! $this->recipientMayBeContacted($message)) {
            return;
        }

        // WaAPI sends one message at a time per instance, and so do we.
        $instanceLock = Cache::lock("instance-send:{$message->whatsapp_instance_id}", self::LOCK_SECONDS);
        if (! $instanceLock->get()) {
            $this->putBack($message, $this->policy->interval($message->campaign, $message->instance));

            return;
        }

        $slot = null;
        try {
            $slot = $this->acquireSlot($message->campaign);
            if ($slot && $this->waitForTurn($message) && $this->claim($message)) {
                $this->submit($message);
            } elseif (! $slot) {
                $this->putBack($message, self::MAX_INLINE_WAIT);
            }
        } finally {
            $slot?->release();
            $instanceLock->release();
        }
    }

    /** A worker died or timed out after claiming the message, so nobody knows whether it was sent. */
    public function markUncertain(CampaignMessage $message, string $detail): void
    {
        $updated = CampaignMessage::query()->whereKey($message->id)->where('status', MessageStatus::Processing)->update([
            'status' => MessageStatus::Uncertain,
            'error_code' => ErrorCategory::UnknownDeliveryOutcome,
            'error_message' => Str::limit($detail, 900),
            'next_attempt_at' => now()->addMinute(),
        ]);

        if ($updated) {
            ReconcileMessage::dispatch($message->id)->delay(60);
        }
    }

    private function submit(CampaignMessage $message): void
    {
        $instance = $message->instance;
        $instance->update(['last_sent_at' => now()]);

        try {
            $result = $this->providers->for($instance->connector)->sendMessage($instance->provider_instance_id, $message->recipient_number, $message->rendered_message, $message->media_url, $message->id);
        } catch (ProviderException $exception) {
            $this->handleFailure($message, $exception);

            return;
        } catch (Throwable $exception) {
            report($exception);
            $this->markUncertain($message, 'The send was interrupted by an internal error.');

            return;
        }

        $this->statuses->confirm($message, $result);
        Campaign::query()->whereKey($message->campaign_id)->update(['consecutive_failures' => 0, 'last_activity_at' => now()]);
        $this->alerts->resolve("rate-limit:{$instance->id}");
        $this->alerts->resolve("api-unavailable:{$instance->connector_id}");
    }

    private function handleFailure(CampaignMessage $message, ProviderException $exception): void
    {
        $category = $exception->category;
        $campaign = $message->campaign;
        $instance = $message->instance;
        $error = ['http_status' => $exception->httpStatus, 'error_code' => $category, 'error_message' => Str::limit($exception->getMessage(), 900)];

        if ($exception->outcomeUnknown) {
            $this->markUncertain($message, $exception->getMessage());
            $message->update(['http_status' => $exception->httpStatus]);
        } elseif ($category === ErrorCategory::RateLimit) {
            // Refused before sending: wait exactly as long as the provider asks, without using up an attempt.
            $until = now()->addSeconds($exception->retryAfter ?? 60);
            $instance->update(['throttled_until' => $until, 'last_throttled_at' => now(), 'next_send_at' => $until]);
            $message->update([...$error, 'error_message' => Str::limit($exception->getMessage().' Automatic retry: '.Format::dateTime($until).'.', 900), 'status' => MessageStatus::Pending, 'attempt_count' => max(0, $message->attempt_count - 1), 'next_attempt_at' => $until]);
            $this->alerts->raise('rate_limit', "rate-limit:{$instance->id}", 'WaAPI send protection is active', "{$instance->name} may send again in {$exception->retryAfter} seconds. Sending continues automatically.", 'warning', route('campaigns.show', $campaign));

            return;
        } elseif (in_array($category, [ErrorCategory::InvalidRecipient, ErrorCategory::RecipientRestriction], true)) {
            $message->update([...$error, 'status' => MessageStatus::Rejected, 'next_attempt_at' => null]);
        } elseif ($category->stopsCampaign()) {
            // Nothing was sent and the problem is the account, so keep the message for after the fix.
            $message->update([...$error, 'status' => MessageStatus::Pending, 'attempt_count' => max(0, $message->attempt_count - 1), 'next_attempt_at' => null]);
        } elseif ($category === ErrorCategory::ConnectionFailure && $message->attempt_count < $this->policy->maxAttempts($campaign)) {
            $message->update([...$error, 'status' => MessageStatus::Pending, 'next_attempt_at' => now()->addSeconds($this->policy->backoff($message->attempt_count, $campaign))]);
        } else {
            $message->update([...$error, 'status' => MessageStatus::Failed, 'next_attempt_at' => null]);
        }

        $this->reactToAccountProblems($campaign, $instance, $exception);
    }

    private function reactToAccountProblems(Campaign $campaign, WhatsappInstance $instance, ProviderException $exception): void
    {
        $category = $exception->category;
        Campaign::query()->whereKey($campaign->id)->update(['last_activity_at' => now()]);

        if ($category->stopsCampaign()) {
            $this->pause($campaign, $exception->getMessage());

            if (in_array($category, [ErrorCategory::InvalidApiKey, ErrorCategory::AuthenticationFailure, ErrorCategory::AccountRestriction], true)) {
                $this->alerts->raise('authentication_failure', "connector-auth:{$instance->connector_id}", 'WhatsApp provider refused access', $exception->getMessage(), 'critical', route('connectors.index'));
            }
            SyncInstanceStatus::dispatch($instance->id);

            return;
        }

        if ($category === ErrorCategory::InvalidRecipient) {
            return;
        }

        if (in_array($category, [ErrorCategory::ApiUnavailable, ErrorCategory::ConnectionFailure, ErrorCategory::Timeout], true)) {
            $this->alerts->raise('api_unavailable', "api-unavailable:{$instance->connector_id}", 'WhatsApp API is not responding', $exception->getMessage(), 'critical', route('connectors.index'));
        }

        Campaign::query()->whereKey($campaign->id)->increment('consecutive_failures');
        if ($campaign->refresh()->consecutive_failures >= (int) $this->settings->get('send_failure_threshold', $campaign->company_id)) {
            $this->pause($campaign, "Paused after {$campaign->consecutive_failures} provider failures in a row. Last error: {$exception->getMessage()}");
        }
    }

    private function pause(Campaign $campaign, string $reason): void
    {
        try {
            $this->campaigns->pause($campaign->refresh(), $reason);
        } catch (ValidationException) {
            // Someone else already paused or cancelled it.
        }
    }

    /** Consent can change between launch and sending, so it is checked again at the last moment. */
    private function recipientMayBeContacted(CampaignMessage $message): bool
    {
        $isSuppressed = ContactSuppression::query()->where('phone', $message->recipient_number)->exists();
        $reason = $message->contact ? $this->audience->exclusionReason($message->campaign, $message->contact, $isSuppressed) : 'contact_removed';

        if (! $reason) {
            return true;
        }

        CampaignMessage::query()->whereKey($message->id)->where('status', MessageStatus::Queued)->update([
            'status' => MessageStatus::Cancelled, 'error_code' => ErrorCategory::RecipientOptedOut, 'next_attempt_at' => null,
            'error_message' => $reason === 'contact_removed' ? 'The contact was removed before sending.' : AudienceEvaluator::REASONS[$reason].' before sending.',
        ]);

        return false;
    }

    private function acquireSlot(Campaign $campaign): ?Lock
    {
        foreach (range(1, max(1, (int) $this->settings->get('send_max_concurrency', $campaign->company_id))) as $number) {
            $lock = Cache::lock("company-send-slot:{$campaign->company_id}:{$number}", self::LOCK_SECONDS);
            if ($lock->get()) {
                return $lock;
            }
        }

        return null;
    }

    /** Enforces spacing even when a backlog of delayed jobs becomes due at once, e.g. after a worker outage. */
    private function waitForTurn(CampaignMessage $message): bool
    {
        $instance = $message->instance->refresh();
        $earliest = $instance->last_sent_at?->copy()->addSeconds($this->policy->interval($message->campaign, $instance));

        if ($instance->throttled_until && (! $earliest || $instance->throttled_until->isAfter($earliest))) {
            $earliest = $instance->throttled_until;
        }

        $wait = $earliest?->isFuture() ? (int) ceil(now()->diffInSeconds($earliest, true)) : 0;

        if ($wait > self::MAX_INLINE_WAIT) {
            $this->putBack($message, $wait);

            return false;
        }
        if ($wait > 0) {
            Sleep::for($wait)->seconds();
        }

        return true;
    }

    private function claim(CampaignMessage $message): bool
    {
        $claimed = CampaignMessage::query()->whereKey($message->id)->where('status', MessageStatus::Queued)
            ->whereHas('campaign', fn ($query) => $query->where('status', CampaignStatus::Processing))
            ->update(['status' => MessageStatus::Processing, 'attempt_count' => $message->attempt_count + 1, 'last_attempt_at' => now(), 'next_attempt_at' => null]) === 1;

        $message->refresh();

        return $claimed;
    }

    private function putBack(CampaignMessage $message, int $seconds = 0): void
    {
        CampaignMessage::query()->whereKey($message->id)->where('status', MessageStatus::Queued)
            ->update(['status' => MessageStatus::Pending, 'next_attempt_at' => $seconds ? now()->addSeconds($seconds) : null]);
    }
}
