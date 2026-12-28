<?php

namespace App\Services;

use App\Enums\ErrorCategory;
use App\Enums\MessageStatus;
use App\Models\CampaignMessage;
use App\Services\WhatsApp\ProviderMessage;

class MessageStatusService
{
    /** Apply a provider acknowledgement. Late, repeated or out-of-order events never move a message backwards. */
    public function apply(CampaignMessage $message, MessageStatus $status, ?string $failure = null, bool $recheckFailed = false): bool
    {
        $now = now();
        $attributes = ['status' => $status, 'provider_status' => $status->value, 'next_attempt_at' => null];

        if ($status === MessageStatus::Failed) {
            $attributes += ['error_code' => ErrorCategory::SendError, 'error_message' => $failure ?? 'No failure details were provided.'];
        } else {
            $attributes += ['error_code' => null, 'error_message' => null, 'accepted_at' => $message->accepted_at ?? $now];
            if (in_array($status, [MessageStatus::Sent, MessageStatus::Delivered, MessageStatus::Read], true)) {
                $attributes['sent_at'] = $message->sent_at ?? $now;
            }
            if (in_array($status, [MessageStatus::Delivered, MessageStatus::Read], true)) {
                $attributes['delivered_at'] = $message->delivered_at ?? $now;
            }
            if ($status === MessageStatus::Read) {
                $attributes['read_at'] = $message->read_at ?? $now;
            }
        }

        $query = CampaignMessage::query()->whereKey($message->id);
        if ($recheckFailed) {
            // A concurrent retry clears the old ID. Never update a newer attempt.
            $query->where('status', MessageStatus::Failed)->where('provider_message_id', $message->provider_message_id);
            $attributes['last_checked_at'] = $now;
        } else {
            $query->whereIn('status', $status->replaceable());
        }
        $updated = $query->update($attributes) === 1;
        $message->refresh();

        return $updated;
    }

    /** Store the provider's identifiers and the state it reported for a message it accepted. */
    public function confirm(CampaignMessage $message, ProviderMessage $result): void
    {
        $message->update(array_filter([
            'provider_message_id' => $result->id,
            'provider_message_key' => $result->key,
            'http_status' => $result->httpStatus,
        ], fn ($value) => $value !== null));

        $this->apply($message, ProviderMessage::statusForAck($result->ack) ?? MessageStatus::Accepted, $result->failure);
    }
}
