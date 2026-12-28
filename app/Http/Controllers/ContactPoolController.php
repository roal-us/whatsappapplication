<?php

namespace App\Http\Controllers;

use App\Enums\CampaignStatus;
use App\Enums\ConsentStatus;
use App\Models\ContactPool;
use App\Models\ContactSuppression;
use App\Services\ActivityLogger;
use App\Services\SettingsService;
use App\Support\DataTable;
use App\Support\Format;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ContactPoolController extends Controller
{
    public function __construct(private ActivityLogger $activity) {}

    public function index(Request $request): View|JsonResponse
    {
        if (! $request->expectsJson()) {
            return view('pools.index');
        }

        return DataTable::respond($request, $this->withCounts(ContactPool::query())->with('creator:id,name'), ['name', 'description'], ['name' => 'name', 'contacts_count' => 'contacts_count', 'created' => 'created_at'], fn (ContactPool $pool) => [
            'id' => $pool->id, 'route_id' => $pool->getRouteKey(),
            'description' => $pool->description,
            'name' => $pool->name,
            ...$this->counts($pool),
            'creator' => $pool->creator?->name,
            'created' => Format::dateTime($pool->created_at),
            'url' => route('pools.show', $pool),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create');
        $pool = ContactPool::create([...$this->validated($request), 'created_by' => $request->user()->id]);
        $this->activity->log('pool created', 'contacts', "Created contact pool {$pool->name}.", $pool);

        return $this->success('Contact pool created.', ['id' => $pool->id, 'route_id' => $pool->getRouteKey(), 'url' => route('pools.show', $pool)], 201);
    }

    public function show(Request $request, ContactPool $pool, SettingsService $settings): View|JsonResponse
    {
        $pool = $this->withCounts(ContactPool::query())->findOrFail($pool->id);

        return $request->expectsJson()
            ? response()->json(['data' => [...$pool->only(['id', 'name', 'description']), 'route_id' => $pool->getRouteKey(), ...$this->counts($pool)]])
            : view('pools.show', ['pool' => $pool, 'counts' => $this->counts($pool), 'customFields' => $pool->customFields, 'countryCode' => $settings->get('default_country_code')]);
    }

    public function update(Request $request, ContactPool $pool): JsonResponse
    {
        Gate::authorize('edit');
        $pool->update($this->validated($request));
        $this->activity->logChanges('pool updated', 'contacts', "Updated contact pool {$pool->name}.", $pool);

        return $this->success('Contact pool updated.');
    }

    public function destroy(ContactPool $pool): JsonResponse
    {
        Gate::authorize('delete');
        abort_if($pool->campaigns()->whereIn('status', CampaignStatus::inUse())->exists(), 422, 'This pool is used by an unfinished campaign.');
        $pool->delete();
        $this->activity->log('pool deleted', 'contacts', "Deleted contact pool {$pool->name}.", $pool);

        return $this->success('Contact pool deleted. Campaign history was kept.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique('contact_pools')->where('company_id', $request->user()->activeCompanyId())->whereNull('deleted_at')->ignore($request->route('pool'))],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);
    }

    private function withCounts(Builder $query): Builder
    {
        return $query->withCount([
            'contacts',
            'contacts as opted_in_count' => fn (Builder $query) => $query->where('consent_status', ConsentStatus::OptedIn),
            'contacts as unsubscribed_count' => fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('consent_status', ConsentStatus::OptedOut)
                ->orWhereIn('phone', ContactSuppression::query()->select('phone'))),
        ])->withSum('imports as invalid_sum', 'invalid_rows')->withSum('imports as duplicate_sum', 'duplicate_rows');
    }

    /** @return array<string, int> Only valid, unique numbers are stored; invalid and duplicate rows were rejected on import. */
    private function counts(ContactPool $pool): array
    {
        $rejected = (int) $pool->invalid_sum + (int) $pool->duplicate_sum;

        return [
            'contacts_count' => (int) $pool->contacts_count,
            'submitted_count' => (int) $pool->contacts_count + $rejected,
            'invalid_count' => (int) $pool->invalid_sum,
            'duplicate_count' => (int) $pool->duplicate_sum,
            'opted_in_count' => (int) $pool->opted_in_count,
            'unsubscribed_count' => (int) $pool->unsubscribed_count,
        ];
    }
}
