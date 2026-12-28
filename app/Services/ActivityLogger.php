<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

class ActivityLogger
{
    private const SENSITIVE = ['password', 'secret', 'token', 'api_key', 'remember'];

    /** @param array<string, mixed> $changes */
    public function log(string $action, string $module, string $description, ?Model $subject = null, array $changes = [], ?User $user = null): void
    {
        $user ??= auth()->user();

        ActivityLog::create([
            'user_id' => $user?->getKey(),
            'user_name' => $user?->name ?? 'System',
            'action' => $action,
            'module' => $module,
            'subject_id' => $subject?->getKey(),
            'description' => Str::limit($description, 250),
            'changes' => $this->sanitize($changes) ?: null,
            'ip_address' => app()->runningInConsole() && ! app()->runningUnitTests() ? null : request()->ip(),
        ]);
    }

    /** Record the attributes that a save just changed. */
    public function logChanges(string $action, string $module, string $description, Model $subject): void
    {
        $this->log($action, $module, $description, $subject, Arr::except($subject->getChanges(), ['updated_at', 'created_at']));
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function sanitize(array $changes): array
    {
        return collect($changes)
            ->map(fn ($value, $key) => Str::contains((string) $key, self::SENSITIVE) ? '[changed]' : (is_string($value) ? Str::limit($value, 200) : $value))
            ->all();
    }
}
