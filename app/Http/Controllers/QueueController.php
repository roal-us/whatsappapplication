<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\QueueJobHistory;
use App\Models\WorkerHeartbeat;
use App\Services\ActivityLogger;
use App\Services\HealthService;
use App\Support\DataTable;
use App\Support\Format;
use App\Support\OpaqueId;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class QueueController extends Controller
{
    /** A send whose outcome is unknown is settled by reconciliation, never by running the job again. */
    private const NOT_RETRYABLE = 'SendWhatsAppMessage';

    public function index(): View
    {
        return view('queue.index', ['companies' => Company::query()->orderBy('name')->get(['id', 'name'])]);
    }

    public function status(HealthService $health): JsonResponse
    {
        return response()->json(['data' => [
            ...$health->queue(),
            'queues' => DB::table('jobs')->selectRaw('queue, count(*) as aggregate')->groupBy('queue')->orderBy('queue')->pluck('aggregate', 'queue'),
            'worker_list' => WorkerHeartbeat::query()->with('company:id,name')->where('last_seen_at', '>=', now()->subDay())->latest('last_seen_at')->limit(20)->get()->map(fn (WorkerHeartbeat $worker) => [
                'name' => $worker->worker, 'company' => $worker->company?->name ?? 'System / idle', 'job' => $worker->current_job, 'started' => Format::dateTime($worker->started_at), 'seen' => $worker->last_seen_at->diffForHumans(), 'is_recent' => $worker->last_seen_at->isAfter(now()->subMinutes(3)),
            ]),
        ]]);
    }

    public function failed(): JsonResponse
    {
        $jobs = DB::table('failed_jobs')->latest('id')->limit(200)->get()->map(function (object $job): array {
            $name = class_basename(json_decode($job->payload, true)['displayName'] ?? 'Unknown job');

            return ['uuid' => $job->uuid, 'job' => $name, 'queue' => $job->queue, 'error' => str($job->exception)->before("\n")->limit(250)->toString(), 'failed' => $job->failed_at, 'retryable' => $name !== self::NOT_RETRYABLE];
        });

        return response()->json(['data' => $jobs]);
    }

    public function history(Request $request): JsonResponse
    {
        $companyId = OpaqueId::decodeOrLegacy($request->input('company_id'), 'companies');
        return DataTable::respond($request, QueueJobHistory::query()->with('company:id,name')->when($companyId, fn ($query, $id) => $query->where('company_id', $id)), ['job', 'queue'], ['job' => 'job', 'queue' => 'queue', 'duration' => 'duration_ms', 'finished' => 'finished_at'], fn (QueueJobHistory $job) => [
            'job' => $job->job, 'company' => $job->company?->name ?? 'System', 'queue' => $job->queue, 'status' => $job->status, 'duration' => $job->duration_ms.' ms', 'error' => $job->error, 'finished' => Format::dateTime($job->finished_at),
        ]);
    }

    public function retry(Request $request, ActivityLogger $activity): JsonResponse
    {
        $data = $request->validate(['uuid' => ['nullable', 'uuid']]);
        $ids = DB::table('failed_jobs')->when($data['uuid'] ?? null, fn ($query, $uuid) => $query->where('uuid', $uuid))->get(['uuid', 'payload'])
            ->reject(fn (object $job) => class_basename(json_decode($job->payload, true)['displayName'] ?? '') === self::NOT_RETRYABLE)->pluck('uuid');
        abort_if($ids->isEmpty(), 422, 'There are no failed jobs that can safely run again.');
        Artisan::call('queue:retry', ['id' => $ids->all()]);
        $activity->log('failed jobs retried', 'queue', "Retried {$ids->count()} failed job(s).");

        return $this->success("{$ids->count()} job(s) queued again.");
    }

    public function clear(ActivityLogger $activity): JsonResponse
    {
        Artisan::call('queue:flush');
        $activity->log('failed jobs cleared', 'queue', 'Cleared the failed jobs list.');

        return $this->success('Failed jobs cleared.');
    }
}
