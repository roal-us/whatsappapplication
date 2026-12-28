<?php

namespace App\Console\Commands;

use App\Models\ApiRequestLog;
use App\Models\ContactImport;
use App\Models\ProviderStatusCheck;
use App\Models\QueueJobHistory;
use App\Models\WebhookEvent;
use App\Models\WorkerHeartbeat;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

#[Signature('system:prune')]
#[Description('Delete old technical logs. Campaign messages and activity logs are never pruned.')]
class PruneOperationalData extends Command
{
    public function handle(): int
    {
        QueueJobHistory::query()->where('finished_at', '<', now()->subDays(7))->delete();
        ProviderStatusCheck::query()->where('created_at', '<', now()->subDays(30))->delete();
        ApiRequestLog::query()->where('created_at', '<', now()->subDays(60))->delete();
        WebhookEvent::query()->where('created_at', '<', now()->subDays(60))->delete();
        WorkerHeartbeat::query()->where('last_seen_at', '<', now()->subDay())->delete();

        ContactImport::query()->where('status', 'uploaded')->where('created_at', '<', now()->subDay())->get()->each(function (ContactImport $import): void {
            Storage::disk('local')->delete($import->path);
            $import->delete();
        });

        return self::SUCCESS;
    }
}
