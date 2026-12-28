<?php

namespace App\Jobs;

use App\Models\CampaignMessage;
use App\Services\MessageReconciler;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ReconcileMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 60;

    public function __construct(public int $messageId)
    {
        $this->onQueue('campaign-dispatch');
    }

    public function handle(MessageReconciler $reconciler): void
    {
        $message = CampaignMessage::with('instance.connector')->find($this->messageId);

        if ($message && $reconciler->resolveUncertain($message)) {
            self::dispatch($message->id)->delay($message->next_attempt_at);
        }
    }
}
