<?php

namespace App\Support;

use App\Services\SettingsService;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

class Format
{
    public static function timezone(): string
    {
        return app(SettingsService::class)->get('timezone');
    }

    public static function dateTime(?CarbonInterface $date): ?string
    {
        return $date?->copy()->setTimezone(self::timezone())->format('d M Y, H:i');
    }

    /** Interpret a datetime-local input in the configured display timezone. */
    public static function parseInput(?string $value): ?Carbon
    {
        return $value ? Carbon::parse($value, self::timezone())->setTimezone(config('app.timezone')) : null;
    }

    public static function forInput(?CarbonInterface $date): ?string
    {
        return $date?->copy()->setTimezone(self::timezone())->format('Y-m-d\TH:i');
    }

    /** Full numbers are only shown to users holding the dedicated permission. */
    public static function phone(?string $phone): string
    {
        return auth()->user()?->can('view full phone numbers') ? '+'.$phone : PhoneNumber::mask($phone);
    }

    public static function percent(int $part, int $whole): float
    {
        return $whole > 0 ? round($part * 100 / $whole, 1) : 0.0;
    }

    public static function messageStatusLabel(string $status): string
    {
        return match ($status) {
            'pending' => 'Waiting to be queued', 'queued' => 'Queued for sending', 'processing' => 'Sending now',
            'accepted' => 'Accepted by WhatsApp', 'sent' => 'Sent', 'delivered' => 'Delivered', 'read' => 'Read',
            'failed' => 'Failed — needs attention', 'rejected' => 'Rejected by WhatsApp', 'uncertain' => 'Checking delivery',
            'cancelled' => 'Cancelled', default => str($status)->replace('_', ' ')->headline()->toString(),
        };
    }
}
