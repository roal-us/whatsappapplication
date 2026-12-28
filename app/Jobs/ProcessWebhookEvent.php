<?php

namespace App\Jobs;

use App\Models\WebhookEvent;
use App\Services\AlertService;
use App\Services\WebhookProcessor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;
use Throwable;

class ProcessWebhookEvent implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [10, 30, 60];

    public function __construct(public int $eventId)
    {
        $this->onQueue('webhook-processing');
    }

    public function handle(WebhookProcessor $processor): void
    {
        $event = WebhookEvent::with('instance.connector')->find($this->eventId);

        if (! $event || $event->status === 'processed') {
            return;
        }

        $result = $processor->process($event);

        // An acknowledgement can overtake the send response that carries the message ID, so look again shortly.
        if ($result === null && $this->attempts() < $this->tries && $this->job?->getConnectionName() !== 'sync') {
            $this->release(10);

            return;
        }

        $event->update(['status' => 'processed', 'result' => $result ?? 'no matching campaign message', 'processed_at' => now()]);
    }

    public function failed(?Throwable $exception): void
    {
        WebhookEvent::query()->whereKey($this->eventId)->update(['status' => 'failed', 'result' => Str::limit((string) $exception?->getMessage(), 240)]);
        app(AlertService::class)->raise('webhook_failure', 'webhook-failure', 'Webhook processing failed', 'An incoming provider event could not be processed.', 'warning', route('health.index'));
    }
}
