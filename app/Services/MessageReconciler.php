<?php

namespace App\Services;

use App\Enums\ErrorCategory;
use App\Enums\MessageStatus;
use App\Exceptions\ProviderException;
use App\Models\CampaignMessage;
use App\Models\ProviderStatusCheck;
use App\Services\WhatsApp\ProviderManager;
use App\Services\WhatsApp\ProviderMessage;

class MessageReconciler
{
    private const MAX_CHECKS = 3;

    public function __construct(private ProviderManager $providers, private MessageStatusService $statuses) {}

    /**
     * Find out what happened to a send whose answer was lost, by looking for it in the recipient's chat.
     * When it cannot be found it is closed as "unknown outcome" and never sent again automatically.
     *
     * @return bool True when another check should follow.
     */
    public function resolveUncertain(CampaignMessage $message): bool
    {
        if ($message->status !== MessageStatus::Uncertain) {
            return false;
        }

        $detail = null;
        try {
            $instance = $message->instance;
            $match = collect($this->providers->for($instance->connector)->recentOutgoing($instance->provider_instance_id, $message->recipient_number))
                ->first(fn (ProviderMessage $candidate) => $this->isSameMessage($message, $candidate));

            if ($match) {
                $this->record($message, 'found');
                $this->statuses->confirm($message, $match);

                return false;
            }
        } catch (ProviderException $exception) {
            $detail = $exception->getMessage();
        }

        $message->update(['check_count' => $message->check_count + 1, 'last_checked_at' => now()]);
        $this->record($message, $detail ? 'check_failed' : 'not_found', $detail);

        if ($message->check_count < self::MAX_CHECKS) {
            $message->update(['next_attempt_at' => now()->addMinutes(2 * $message->check_count)]);

            return true;
        }

        $message->update([
            'status' => MessageStatus::Failed, 'next_attempt_at' => null, 'error_code' => ErrorCategory::UnknownDeliveryOutcome,
            'error_message' => 'The provider never confirmed this message. It is not retried automatically because it may have been delivered.',
        ]);

        return false;
    }

    public function recheckFailed(CampaignMessage $message): string
    {
        $instance = $message->instance;
        $found = $this->providers->for($instance->connector)->findMessage($instance->provider_instance_id, $message->provider_message_id);
        if (! $found || $found->id !== $message->provider_message_id || $found->ack === null || $found->ack > 4) {
            $this->record($message, 'unverified');

            return 'WaAPI returned no matching status. The original error was kept.';
        }

        $status = ProviderMessage::statusForAck($found->ack);
        $this->record($message, $status->value);
        if ($status === MessageStatus::Failed && $found->failure === ProviderMessage::failureForAck($found->ack)) {
            return "WaAPI confirmed failure (ACK {$found->ack}) without further details. The original error was kept.";
        }

        if (! $this->statuses->apply($message, $status, $found->failure, recheckFailed: true)) {
            return 'The message changed during the check. Refresh to see its latest status.';
        }

        return $found->failure ?? "WaAPI reports {$status->value} (ACK {$found->ack}).";
    }

    /** Poll the acknowledgement of an accepted message; keeps statuses moving when webhooks cannot reach us. */
    public function refresh(CampaignMessage $message): void
    {
        $message->update(['last_checked_at' => now(), 'check_count' => $message->check_count + 1]);
        $instance = $message->instance;
        $found = $this->providers->for($instance->connector)->findMessage($instance->provider_instance_id, $message->provider_message_id);
        $status = ProviderMessage::statusForAck($found?->ack);
        $this->record($message, $status?->value ?? 'not_found');

        if ($status) {
            $this->statuses->apply($message, $status, $found->failure);
        }
    }

    private function isSameMessage(CampaignMessage $message, ProviderMessage $candidate): bool
    {
        return $candidate->key !== null
            && trim((string) $candidate->body) === trim($message->rendered_message)
            && $candidate->timestamp >= $message->last_attempt_at->timestamp - 30
            && ! CampaignMessage::query()->where('provider_message_key', $candidate->key)->exists();
    }

    private function record(CampaignMessage $message, string $result, ?string $detail = null): void
    {
        ProviderStatusCheck::create(['whatsapp_instance_id' => $message->whatsapp_instance_id, 'campaign_message_id' => $message->id, 'kind' => 'message', 'result' => $result, 'detail' => $detail]);
    }
}
