<?php

namespace App\Services;

use App\Models\Connector;
use App\Models\QueueJobHistory;
use App\Models\WebhookEvent;
use App\Models\WhatsappInstance;
use App\Models\WorkerHeartbeat;
use App\Support\Format;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

class HealthService
{
    public const SCHEDULER_KEY = 'scheduler-last-run';

    public function __construct(private SettingsService $settings) {}

    /** @return array<string, mixed> */
    public function queue(): array
    {
        $now = now()->timestamp;
        $total = DB::table('jobs')->count();
        $processing = DB::table('jobs')->whereNotNull('reserved_at')->count();
        $delayed = DB::table('jobs')->whereNull('reserved_at')->where('available_at', '>', $now)->count();
        $oldest = DB::table('jobs')->whereNull('reserved_at')->where('available_at', '<=', $now)->min('available_at');
        $last = QueueJobHistory::query()->where('status', 'completed')->latest('finished_at')->first();

        return [
            'total' => $total,
            'pending' => $total - $processing - $delayed,
            'processing' => $processing,
            'delayed' => $delayed,
            'failed' => DB::table('failed_jobs')->count(),
            'completed' => QueueJobHistory::query()->where('status', 'completed')->where('finished_at', '>=', now()->subDay())->count(),
            'average_ms' => (int) round((float) QueueJobHistory::query()->where('status', 'completed')->where('finished_at', '>=', now()->subDay())->avg('duration_ms')),
            'last_success' => Format::dateTime($last?->finished_at),
            'workers' => $this->activeWorkers(),
            'waiting_seconds' => $oldest ? max(0, $now - (int) $oldest) : 0,
        ];
    }

    public function activeWorkers(): int
    {
        // A worker busy with one long job cannot beat, so it gets more time before it counts as gone.
        return WorkerHeartbeat::query()
            ->where('last_seen_at', '>=', now()->subMinutes((int) $this->settings->get('worker_stale_minutes')))
            ->orWhere(fn ($query) => $query->whereNotNull('current_job')->where('last_seen_at', '>=', now()->subMinutes(10)))
            ->count();
    }

    /** @return list<array{name: string, status: string, detail: string}> Status is ok, warning or down. */
    public function checks(): array
    {
        $queue = $this->queue();
        $lastRun = Cache::get(self::SCHEDULER_KEY);
        $schedulerAge = $lastRun ? now()->timestamp - (int) $lastRun : null;
        // Shared hosting starts a short-lived worker from the scheduler and stops it when the
        // queue is empty. Treat that mode as healthy while scheduling is current and no work is
        // stuck or failed; a permanent worker heartbeat is still preferred when one is present.
        $scheduledWorkerHealthy = $schedulerAge !== null
            && $schedulerAge < 180
            && $queue['waiting_seconds'] <= 120
            && $queue['failed'] === 0;
        $workerHealthy = $queue['workers'] > 0 || $scheduledWorkerHealthy;
        $connectors = Connector::query()->where('is_active', true)->get();
        $failing = $connectors->filter(fn (Connector $connector) => $connector->last_test_status && $connector->last_test_status !== 'success');
        $connected = WhatsappInstance::query()->where('status', 'ready')->count();
        $instances = WhatsappInstance::query()->count();
        $webhookFailures = WebhookEvent::query()->where('status', 'failed')->where('created_at', '>=', now()->subDay())->count();
        $freeBytes = @disk_free_space(storage_path());

        return [
            $this->check('Database', function (): array {
                $started = hrtime(true);
                DB::select('select 1');

                return ['ok', 'Responded in '.round((hrtime(true) - $started) / 1_000_000, 1).' ms'];
            }),
            $this->check('Cache', function (): array {
                Cache::put('health-probe', 'ok', 30);

                return Cache::get('health-probe') === 'ok' ? ['ok', 'Read and write work'] : ['down', 'A cached value could not be read back'];
            }),
            ['name' => 'Scheduler', 'status' => $schedulerAge !== null && $schedulerAge < 180 ? 'ok' : 'down', 'detail' => $lastRun ? 'Last run '.Carbon::createFromTimestamp($lastRun)->diffForHumans() : 'Has never run. Start schedule:work or add the cron entry.'],
            ['name' => 'Queue workers', 'status' => $workerHealthy ? 'ok' : 'down', 'detail' => $queue['workers'] > 0 ? $queue['workers'].' active' : ($scheduledWorkerHealthy ? 'Scheduled worker runs every minute' : 'No worker is available to process waiting jobs')],
            ['name' => 'Queue backlog', 'status' => $queue['waiting_seconds'] > 300 ? 'warning' : 'ok', 'detail' => $queue['waiting_seconds'] > 0 ? "Oldest job has waited {$queue['waiting_seconds']} s" : 'No jobs are waiting'],
            ['name' => 'Failed jobs', 'status' => $queue['failed'] > 0 ? 'warning' : 'ok', 'detail' => $queue['failed'].' in the failed jobs list'],
            ['name' => 'Provider API', 'status' => $connectors->isEmpty() ? 'warning' : ($failing->isNotEmpty() ? 'down' : 'ok'), 'detail' => $connectors->isEmpty() ? 'No active connector configured' : ($failing->isNotEmpty() ? $failing->first()->name.': '.$failing->first()->last_test_message : $connectors->count().' active connector(s)')],
            ['name' => 'WhatsApp instances', 'status' => $connected > 0 ? ($connected < $instances ? 'warning' : 'ok') : 'warning', 'detail' => "{$connected} of {$instances} connected"],
            ['name' => 'Webhooks', 'status' => $webhookFailures > 0 ? 'warning' : 'ok', 'detail' => "{$webhookFailures} failed in the last 24 hours"],
            ['name' => 'Disk space', 'status' => $freeBytes !== false && $freeBytes < 1024 ** 3 ? 'warning' : 'ok', 'detail' => $freeBytes !== false ? round($freeBytes / 1024 ** 3, 1).' GB free' : 'Unknown'],
        ];
    }

    /** One word for the top bar. Cached because every page asks for it. */
    public function overall(?array $checks = null): string
    {
        $key = 'health-overall:'.(auth()->user()?->activeCompanyId() ?? 'system');
        if ($checks === null && ($cached = Cache::get($key)) !== null) {
            return $cached;
        }

        $statuses = array_column($checks ?? $this->checks(), 'status');
        $overall = in_array('down', $statuses, true) ? 'down' : (in_array('warning', $statuses, true) ? 'warning' : 'ok');
        Cache::put($key, $overall, 30);

        return $overall;
    }

    /** @return array{name: string, status: string, detail: string} */
    private function check(string $name, callable $probe): array
    {
        try {
            [$status, $detail] = $probe();
        } catch (Throwable $exception) {
            report($exception);
            [$status, $detail] = ['down', 'Check failed. See the application log.'];
        }

        return ['name' => $name, 'status' => $status, 'detail' => $detail];
    }
}
