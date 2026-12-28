<?php

namespace App\Jobs;

use App\Models\CampaignMessage;
use App\Services\MessageSender;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class SendWhatsAppMessage implements ShouldQueue
{
    use Queueable;

    /** Never retried by the queue: the message row decides whether another attempt is safe. */
    public int $tries = 1;

    public int $timeout = 90;

    public bool $failOnTimeout = true;

    public function __construct(public int $messageId) {}

    public function handle(MessageSender $sender): void
    {
        $sender->send($this->messageId);
    }

    public function failed(?Throwable $exception): void
    {
        if ($message = CampaignMessage::find($this->messageId)) {
            app(MessageSender::class)->markUncertain($message, 'The worker stopped while this message was being sent.');
        }
    }
}
