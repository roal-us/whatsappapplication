<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class SystemAlert extends Notification
{
    public function __construct(public string $alertType, public string $title, public string $body, public string $severity, public ?string $url) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return ['type' => $this->alertType, 'title' => $this->title, 'body' => $this->body, 'severity' => $this->severity, 'url' => $this->url];
    }
}
