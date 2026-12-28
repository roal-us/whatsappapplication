<?php

namespace App\Jobs;

use App\Models\ContactImport;
use App\Services\ActivityLogger;
use App\Services\ContactImportService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ProcessContactImport implements ShouldQueue
{
    use Queueable;

    private const CHUNKS_PER_JOB = 10;

    public int $tries = 3;

    public int $timeout = 300;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public function __construct(public int $importId)
    {
        $this->onQueue('contact-import');
    }

    public function handle(ContactImportService $service, ActivityLogger $activity): void
    {
        $import = ContactImport::find($this->importId);

        if (! $import || $import->status !== 'processing') {
            return;
        }

        if ($service->processNext($import, self::CHUNKS_PER_JOB)) {
            self::dispatch($import->id);

            return;
        }

        $import->update(['status' => 'completed', 'completed_at' => now()]);
        Storage::disk('local')->delete($import->path);
        $activity->log('contact import', 'contacts', "Imported {$import->imported_rows} of {$import->total_rows} rows from {$import->original_name}.", $import->pool);
    }

    public function failed(?Throwable $exception): void
    {
        ContactImport::query()->whereKey($this->importId)->update(['status' => 'failed', 'error_message' => 'The import stopped unexpectedly. Rows imported so far were kept.']);
    }
}
