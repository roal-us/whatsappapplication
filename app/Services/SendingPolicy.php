<?php

namespace App\Services;

use App\Models\Campaign;
use App\Models\WhatsappInstance;
use App\Support\Format;
use Illuminate\Support\Carbon;

/** Resolves the sending configuration: administrator limits first, stricter campaign options on top. */
class SendingPolicy
{
    public function __construct(private SettingsService $settings) {}

    /**
     * Normal spacing is the minimum interval. After the provider throttled the instance we slow down
     * to the maximum interval for an hour instead of pushing against its limits.
     */
    public function interval(Campaign $campaign, WhatsappInstance $instance): int
    {
        $minimum = max((int) $this->settings->get('send_min_interval', $campaign->company_id), (int) ($campaign->sending_options['min_interval'] ?? 0));
        $maximum = max($minimum, (int) $this->settings->get('send_max_interval', $campaign->company_id));

        return $instance->last_throttled_at?->isAfter(now()->subHour()) ? $maximum : $minimum;
    }

    public function batchSize(Campaign $campaign): int
    {
        return max(1, (int) $this->settings->get('send_batch_size', $campaign->company_id));
    }

    public function maxAttempts(Campaign $campaign): int
    {
        return max(1, (int) $this->settings->get('send_max_attempts', $campaign->company_id));
    }

    public function backoff(int $attempt, Campaign $campaign): int
    {
        return min(3600, (int) $this->settings->get('send_retry_backoff', $campaign->company_id) * 2 ** max(0, $attempt - 1));
    }

    public function queue(Campaign $campaign): string
    {
        return ($campaign->sending_options['priority'] ?? 'normal') === 'high' ? 'whatsapp-send-high' : 'whatsapp-send';
    }

    /** @return array{0: string|null, 1: string|null} */
    public function window(Campaign $campaign): array
    {
        $options = $campaign->sending_options ?? [];

        return isset($options['window_start'], $options['window_end'])
            ? [$options['window_start'], $options['window_end']]
            : [$this->settings->get('window_start', $campaign->company_id), $this->settings->get('window_end', $campaign->company_id)];
    }

    /** Seconds until sending is allowed again; 0 while inside the processing window. */
    public function secondsUntilWindow(Campaign $campaign): int
    {
        [$start, $end] = $this->window($campaign);

        if (! $start || ! $end || $start === $end) {
            return 0;
        }

        $now = Carbon::now(Format::timezone());
        $time = $now->format('H:i');
        $isOpen = $start < $end ? ($time >= $start && $time < $end) : ($time >= $start || $time < $end);

        if ($isOpen) {
            return 0;
        }

        $opens = $now->copy()->setTimeFromTimeString($start);

        return (int) ceil($now->diffInSeconds($opens->isPast() ? $opens->addDay() : $opens, true));
    }
}
