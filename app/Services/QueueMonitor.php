<?php

namespace App\Services;

use App\Models\Campaign;
use App\Models\CampaignMessage;
use App\Models\ContactImport;
use App\Models\QueueJobHistory;
use App\Models\WebhookEvent;
use App\Models\WhatsappInstance;
use App\Models\WorkerHeartbeat;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\Looping;
use Illuminate\Queue\Events\WorkerStopping;
use Illuminate\Support\Str;

/** Records worker heartbeats and job history from inside the queue workers. */
class QueueMonitor
{
    private const HEARTBEAT_SECONDS = 15;

    private int $lastBeat = 0;

    private int $jobStarted = 0;

    private ?string $startedAt = null;

    public function subscribe(Dispatcher $events): void
    {
        $events->listen(Looping::class, fn () => $this->beat(null));
        $events->listen(WorkerStopping::class, fn () => WorkerHeartbeat::query()->whereKey($this->worker())->delete());
        $events->listen(JobProcessing::class, function (JobProcessing $event): void {
            if ($event->connectionName !== 'sync') {
                $this->jobStarted = hrtime(true);
                $this->beat(class_basename($event->job->resolveName()), true, $this->companyId($event));
            }
        });
        $events->listen(JobProcessed::class, function (JobProcessed $event): void {
            // Released jobs also raise this event, and failed ones are recorded below.
            if (! $event->job->isReleased() && ! $event->job->hasFailed()) {
                $this->record($event, 'completed');
            }
        });
        $events->listen(JobFailed::class, fn (JobFailed $event) => $this->record($event, 'failed', $event->exception->getMessage()));
    }

    private function beat(?string $job, bool $force = false, ?int $companyId = null): void
    {
        if (! $force && time() - $this->lastBeat < self::HEARTBEAT_SECONDS) {
            return;
        }

        $this->lastBeat = time();
        $this->startedAt ??= now()->toDateTimeString();
        WorkerHeartbeat::query()->upsert([['worker' => $this->worker(), 'company_id' => $companyId, 'current_job' => $job, 'started_at' => $this->startedAt, 'last_seen_at' => now()->toDateTimeString()]], ['worker'], ['company_id', 'current_job', 'last_seen_at']);
    }

    private function record(JobProcessed|JobFailed $event, string $status, ?string $error = null): void
    {
        if ($event->connectionName === 'sync') {
            return;
        }

        QueueJobHistory::create([
            'company_id' => $this->companyId($event),
            'job' => class_basename($event->job->resolveName()),
            'queue' => $event->job->getQueue(),
            'status' => $status,
            'duration_ms' => $this->jobStarted ? (int) ((hrtime(true) - $this->jobStarted) / 1_000_000) : 0,
            'worker' => $this->worker(),
            'error' => $error ? Str::limit($error, 450) : null,
            'finished_at' => now(),
        ]);
        $this->lastBeat = 0;
    }

    private function companyId(JobProcessing|JobProcessed|JobFailed $event): ?int
    {
        $payload = $event->job->payload();
        $command = @unserialize($payload['data']['command'] ?? '', ['allowed_classes' => true]);
        if (! is_object($command)) {
            return null;
        }
        if (isset($command->campaignId)) {
            return Campaign::withoutGlobalScope('company')->whereKey($command->campaignId)->value('company_id');
        }
        if (isset($command->messageId)) {
            return CampaignMessage::query()->join('campaigns', 'campaigns.id', '=', 'campaign_messages.campaign_id')->where('campaign_messages.id', $command->messageId)->value('campaigns.company_id');
        }
        if (isset($command->importId)) {
            return ContactImport::withoutGlobalScope('company')->whereKey($command->importId)->value('company_id');
        }
        if (isset($command->instanceId)) {
            return WhatsappInstance::withoutGlobalScope('company')->whereKey($command->instanceId)->value('company_id');
        }
        if (isset($command->eventId)) {
            return WebhookEvent::query()->join('whatsapp_instances', 'whatsapp_instances.id', '=', 'webhook_events.whatsapp_instance_id')->where('webhook_events.id', $command->eventId)->value('whatsapp_instances.company_id');
        }

        return null;
    }

    private function worker(): string
    {
        return gethostname().':'.getmypid();
    }
}
