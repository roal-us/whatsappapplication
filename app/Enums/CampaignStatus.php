<?php

namespace App\Enums;

enum CampaignStatus: string
{
    case Draft = 'draft';
    case Validated = 'validated';
    case Scheduled = 'scheduled';
    case Processing = 'processing';
    case Paused = 'paused';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case Failed = 'failed';

    public function isEditable(): bool
    {
        return in_array($this, [self::Draft, self::Validated], true);
    }

    public function canPause(): bool
    {
        return in_array($this, [self::Processing, self::Scheduled], true);
    }

    public function canCancel(): bool
    {
        return in_array($this, [self::Scheduled, self::Processing, self::Paused], true);
    }

    public function canRetry(): bool
    {
        return in_array($this, [self::Processing, self::Paused, self::Completed, self::Failed], true);
    }

    /** @return list<self> Campaigns that still depend on their pool, template and instance. */
    public static function inUse(): array
    {
        return [self::Draft, self::Validated, self::Scheduled, self::Processing, self::Paused];
    }
}
