<?php

namespace App\Jobs;

use App\Models\WhatsappInstance;
use App\Services\InstanceService;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SyncInstanceStatus implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 60;

    public int $uniqueFor = 120;

    public function __construct(public int $instanceId)
    {
        $this->onQueue('webhook-processing');
    }

    public function uniqueId(): string
    {
        return (string) $this->instanceId;
    }

    public function handle(InstanceService $instances): void
    {
        if ($instance = WhatsappInstance::with('connector')->find($this->instanceId)) {
            $instances->sync($instance);
        }
    }
}
