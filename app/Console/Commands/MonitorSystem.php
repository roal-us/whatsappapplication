<?php

namespace App\Console\Commands;

use App\Jobs\SyncInstanceStatus;
use App\Models\WhatsappInstance;
use App\Services\AlertService;
use App\Services\HealthService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('system:monitor')]
#[Description('Check queue workers and instance connections and raise alerts')]
class MonitorSystem extends Command
{
    public function handle(HealthService $health, AlertService $alerts): int
    {
        $queue = $health->queue();

        if ($queue['workers'] === 0 && $queue['waiting_seconds'] > 120) {
            $alerts->raise('worker_stopped', 'queue-worker', 'Queue worker stopped', "{$queue['pending']} job(s) are waiting and no worker is running.", 'critical', route('queue.index'), 'manage queue');
        } elseif ($queue['workers'] > 0) {
            $alerts->resolve('queue-worker');
        }

        WhatsappInstance::query()->whereHas('connector', fn ($query) => $query->where('is_active', true))->pluck('id')
            ->each(fn (int $id) => SyncInstanceStatus::dispatch($id));

        return self::SUCCESS;
    }
}
