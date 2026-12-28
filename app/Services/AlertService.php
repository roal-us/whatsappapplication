<?php

namespace App\Services;

use App\Models\AlertIncident;
use App\Models\User;
use App\Notifications\SystemAlert;
use App\Notifications\SystemAlertMail;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Permission;

class AlertService
{
    private const REMIND_AFTER_HOURS = 6;

    public function __construct(private SettingsService $settings) {}

    /** Notify once per open incident; repeats only bump a counter until it is resolved or becomes stale. */
    public function raise(string $type, string $fingerprint, string $title, string $body, string $severity = 'warning', ?string $url = null, string $permission = 'manage connectors', ?User $also = null): void
    {
        $incident = AlertIncident::firstOrCreate(['fingerprint' => $fingerprint], ['type' => $type, 'last_notified_at' => now()]);

        if (! $incident->wasRecentlyCreated) {
            $isRepeat = $incident->is_open && $incident->last_notified_at?->isAfter(now()->subHours(self::REMIND_AFTER_HOURS));
            $incident->forceFill(['is_open' => true, 'resolved_at' => null, 'occurrences' => $incident->occurrences + 1, 'last_notified_at' => $isRepeat ? $incident->last_notified_at : now()])->save();

            if ($isRepeat) {
                return;
            }
        }

        if (! in_array($type, (array) $this->settings->get('alert_types'), true)) {
            return;
        }

        $recipients = Permission::query()->where('name', $permission)->exists()
            ? User::permission($permission)->where('is_active', true)->get()
            : User::query()->whereRaw('1 = 0')->get();

        if ($also?->is_active) {
            $recipients = $recipients->push($also)->unique('id');
        }

        // Stored immediately, not queued: a "worker stopped" alert must not wait for a worker.
        Notification::sendNow($recipients, new SystemAlert($type, $title, $body, $severity, $url));

        if ($this->settings->get('alert_email')) {
            Notification::send($recipients, new SystemAlertMail($title, $body, $url));
        }
    }

    public function resolve(string $fingerprint): void
    {
        AlertIncident::query()->where('fingerprint', $fingerprint)->where('is_open', true)->update(['is_open' => false, 'resolved_at' => now()]);
    }
}
