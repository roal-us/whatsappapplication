<?php

namespace App\Enums;

enum MessageStatus: string
{
    case Pending = 'pending';
    case Queued = 'queued';
    case Processing = 'processing';
    case Uncertain = 'uncertain';
    case Accepted = 'accepted';
    case Sent = 'sent';
    case Delivered = 'delivered';
    case Read = 'read';
    case Failed = 'failed';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';

    /** @return list<self> Statuses a provider-confirmed state may replace, so late events never move a message backwards. */
    public function replaceable(): array
    {
        $unconfirmed = [self::Processing, self::Uncertain];

        return match ($this) {
            self::Accepted => $unconfirmed,
            self::Sent, self::Failed => [...$unconfirmed, self::Accepted],
            self::Delivered => [...$unconfirmed, self::Accepted, self::Sent],
            self::Read => [...$unconfirmed, self::Accepted, self::Sent, self::Delivered],
            default => [],
        };
    }

    /** @return list<self> */
    public static function open(): array
    {
        return [self::Pending, self::Queued, self::Processing, self::Uncertain];
    }
}
