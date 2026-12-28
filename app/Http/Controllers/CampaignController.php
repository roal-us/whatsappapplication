<?php

namespace App\Http\Controllers;

use App\Enums\CampaignStatus;
use App\Http\Requests\SaveCampaignRequest;
use App\Models\Campaign;
use App\Models\Contact;
use App\Models\ContactPool;
use App\Models\MessageTemplate;
use App\Models\User;
use App\Models\WhatsappInstance;
use App\Services\ActivityLogger;
use App\Services\AudienceEvaluator;
use App\Services\CampaignService;
use App\Services\CampaignStatisticsService;
use App\Services\SettingsService;
use App\Services\TemplateRenderer;
use App\Support\DataTable;
use App\Support\Format;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class CampaignController extends Controller
{
    public function __construct(private ActivityLogger $activity, private SettingsService $settings) {}

    public function index(Request $request): View|JsonResponse
    {
        if (! $request->expectsJson()) {
            return view('campaigns.index', ['statuses' => CampaignStatus::cases()]);
        }

        $query = Campaign::query()->visibleTo($request->user())->with(['pool:id,name,deleted_at', 'template:id,name,deleted_at', 'statistics'])
            ->when(CampaignStatus::tryFrom((string) $request->input('status')), fn ($query, $status) => $query->where('status', $status));

        return DataTable::respond($request, $query, ['name'], ['id' => 'id', 'name' => 'name', 'status' => 'status', 'created' => 'created_at'], function (Campaign $campaign) use ($request): array {
            $statistics = $campaign->statistics;

            return [
                'id' => $campaign->id,
                'route_id' => $campaign->getRouteKey(),
                'name' => $campaign->name,
                'pool' => $campaign->pool?->name,
                'template' => $campaign->template?->name,
                'status' => $campaign->status->value,
                'total' => (int) $statistics?->total,
                'eligible' => (int) $statistics?->eligible,
                'excluded' => (int) $statistics?->excluded,
                'queued' => (int) $statistics?->queued,
                'pending' => (int) $statistics?->pending,
                'failed' => (int) $statistics?->failed + (int) $statistics?->rejected,
                ...CampaignStatisticsService::funnel($statistics),
                'created' => Format::dateTime($campaign->created_at),
                'scheduled' => Format::dateTime($campaign->scheduled_at),
                'url' => route('campaigns.show', $campaign),
                'actions' => self::actions($campaign, $request->user()),
            ];
        });
    }

    public function create(): View
    {
        Gate::authorize('create');

        return $this->form(new Campaign);
    }

    public function store(SaveCampaignRequest $request): JsonResponse
    {
        $campaign = Campaign::create([...$request->campaignAttributes(), 'created_by' => $request->user()->id]);
        $campaign->assignees()->sync($request->validated('assignees') ?? []);
        $campaign->selectedContacts()->sync($request->input('audience_mode') === 'selected' ? $request->validated('contact_ids', []) : []);
        $this->activity->log('campaign created', 'campaigns', "Created campaign {$campaign->name}.", $campaign);

        return $this->success('Campaign saved as draft.', ['id' => $campaign->id, 'route_id' => $campaign->getRouteKey()], 201)->setData([
            'success' => true, 'message' => 'Campaign saved as draft.', 'data' => ['id' => $campaign->id, 'route_id' => $campaign->getRouteKey()], 'redirect' => route('campaigns.show', $campaign),
        ]);
    }

    public function show(Request $request, Campaign $campaign): View
    {
        Gate::authorize('viewCampaign', $campaign);
        $campaign->load(['connector', 'instance', 'pool', 'template', 'creator', 'assignees:id,name']);

        return view('campaigns.show', ['campaign' => $campaign, 'actions' => self::actions($campaign, $request->user()), 'reasons' => AudienceEvaluator::REASONS]);
    }

    public function edit(Campaign $campaign): View|RedirectResponse
    {
        Gate::authorize('updateCampaign', $campaign);

        return $campaign->status->isEditable() ? $this->form($campaign) : redirect()->route('campaigns.show', $campaign);
    }

    public function update(SaveCampaignRequest $request, Campaign $campaign): JsonResponse
    {
        Gate::authorize('updateCampaign', $campaign);

        // Guarded by status, so an edit cannot slip in while the campaign is being started.
        $campaign->fill([...$request->campaignAttributes(), 'status' => CampaignStatus::Draft, 'validated_at' => null]);
        $dirty = $campaign->getDirty();
        $updated = $dirty === [] || Campaign::query()->whereKey($campaign->id)->whereIn('status', [CampaignStatus::Draft, CampaignStatus::Validated])->update($dirty) === 1;
        abort_unless($campaign->getOriginal('status')->isEditable() && $updated, 422, 'A started campaign can no longer be changed.');
        $campaign->assignees()->sync($request->validated('assignees') ?? []);
        $campaign->selectedContacts()->sync($request->input('audience_mode') === 'selected' ? $request->validated('contact_ids', []) : []);
        $this->activity->log('campaign updated', 'campaigns', "Updated campaign {$campaign->name}.", $campaign, ['fields' => array_keys($dirty)]);

        return response()->json(['success' => true, 'message' => 'Campaign saved as draft.', 'redirect' => route('campaigns.show', $campaign)]);
    }

    public function destroy(Campaign $campaign): JsonResponse
    {
        Gate::authorize('deleteCampaign', $campaign);
        abort_unless($campaign->status->isEditable(), 422, 'Only drafts can be deleted. Started campaigns are kept as history.');
        $campaign->delete();
        $this->activity->log('campaign deleted', 'campaigns', "Deleted draft campaign {$campaign->name}.", $campaign);

        return $this->success('Draft deleted.');
    }

    /** Evaluate unsaved wizard input: audience, consent, missing data and real rendered messages. */
    public function preview(SaveCampaignRequest $request, CampaignService $campaigns, TemplateRenderer $renderer, AudienceEvaluator $audience): JsonResponse
    {
        $campaign = new Campaign($request->campaignAttributes());
        $campaign->setRelation('selectedContacts', Contact::query()->whereIn('id', $request->validated('contact_ids', []))->get());
        $result = $campaigns->check($campaign);

        return response()->json(['data' => [
            'errors' => $result['errors'],
            'audience' => self::presentAudience($result['audience']),
            'messages' => Contact::query()->where('contact_pool_id', $campaign->contact_pool_id)
                ->when($campaign->audience_mode === 'selected', fn ($query) => $query->whereIn('id', $request->validated('contact_ids', [])))
                ->orderBy('id')->limit(3)->get()->map(fn (Contact $contact) => [
                    'name' => $contact->name, 'phone' => Format::phone($contact->phone), ...$renderer->render($campaign->messageBody(), [...$audience->sharedValues($campaign), ...$contact->templateValues()]),
                ]),
        ]]);
    }

    /**
     * @param  array<string, mixed>  $audience
     * @return array<string, mixed>
     */
    public static function presentAudience(array $audience): array
    {
        return [
            ...$audience,
            'reasons' => collect($audience['reasons'])->filter()->mapWithKeys(fn (int $count, string $reason) => [AudienceEvaluator::REASONS[$reason] => $count]),
            'samples' => array_map(fn (array $sample) => [...$sample, 'phone' => Format::phone($sample['phone'])], $audience['samples']),
        ];
    }

    /** @return array<string, bool> Which buttons make sense for this user and status. The server checks again on use. */
    public static function actions(Campaign $campaign, User $user): array
    {
        $status = $campaign->status;

        return [
            'edit' => $status->isEditable() && $user->can('edit'),
            'validate' => $status->isEditable() && $user->can('edit'),
            'start' => $status->isEditable() && $user->can('start campaign'),
            'pause' => $status->canPause() && $user->can('pause campaign'),
            'resume' => $status === CampaignStatus::Paused && $user->can('resume campaign'),
            'cancel' => $status->canCancel() && $user->can('cancel campaign'),
            'retry' => $status->canRetry() && $user->can('retry failed messages'),
            'delete' => $status->isEditable() && $user->can('delete'),
        ];
    }

    private function form(Campaign $campaign): View
    {
        return view('campaigns.form', [
            'campaign' => $campaign,
            'assigned' => $campaign->exists ? $campaign->assignees()->pluck('users.id')->all() : [],
            'selectedContacts' => $campaign->exists ? $campaign->selectedContacts()->pluck('contacts.id')->all() : [],
            'contacts' => Contact::query()->whereHas('pool')->orderBy('name')->limit(1000)->get(['id', 'contact_pool_id', 'name', 'phone']),
            'instances' => WhatsappInstance::query()->with('connector:id,name,is_active')->whereHas('connector', fn ($query) => $query->where('is_active', true)->whereNull('deleted_at'))->orderBy('name')->get(),
            'pools' => ContactPool::query()->withCount('contacts')->orderBy('name')->get(),
            'templates' => MessageTemplate::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'category', 'body']),
            'users' => User::query()->whereHas('companies', fn ($query) => $query->whereKey(auth()->user()->activeCompanyId()))->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'defaultInstance' => $this->settings->get('default_instance_id'),
            'minInterval' => $this->settings->get('send_min_interval'),
            'timezone' => Format::timezone(),
        ]);
    }
}
