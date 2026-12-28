<?php

namespace App\Http\Controllers;

use App\Enums\MessageStatus;
use App\Models\ActivityLog;
use App\Models\Campaign;
use App\Models\CampaignMessage;
use App\Models\Company;
use App\Models\Contact;
use App\Models\ContactPool;
use App\Services\CampaignStatisticsService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** One dashboard whose sections follow the user's role and permissions. */
class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        $canView = $user->can('view');
        $isManager = $user->hasRole('Campaign Manager');
        $isCompanyAdmin = $user->hasRole('Admin') && ! $user->hasRole('Super Admin');

        // Campaign managers start from their own work; operators only ever see assigned campaigns.
        $scope = fn (): Builder => Campaign::query()->visibleTo($user)->when($isManager, fn (Builder $query) => $query->where('campaigns.created_by', $user->id));
        $statuses = $canView ? $scope()->toBase()->selectRaw('status, count(*) as aggregate')->groupBy('status')->pluck('aggregate', 'status') : collect();
        $messages = $canView ? CampaignMessage::query()->whereIn('campaign_id', $scope()->select('campaigns.id'))->toBase()->selectRaw('status, count(*) as aggregate')->groupBy('status')->pluck('aggregate', 'status')->all() : [];

        return view('dashboard', [
            'canView' => $canView,
            'isCompanyAdmin' => $isCompanyAdmin,
            'campaignsTitle' => $isManager ? 'My campaigns' : ($user->can('view all campaigns') ? 'Campaigns' : 'Assigned campaigns'),
            'campaignCounts' => [
                'Total' => (int) $statuses->sum(),
                'Draft' => (int) $statuses->get('draft') + (int) $statuses->get('validated'),
                'Scheduled' => (int) $statuses->get('scheduled'),
                'Active' => (int) $statuses->get('processing') + (int) $statuses->get('paused'),
                'Completed' => (int) $statuses->get('completed'),
                'Failed' => (int) $statuses->get('failed'),
            ],
            'messageTotal' => array_sum($messages),
            'funnel' => CampaignStatisticsService::funnel($messages),
            'failedMessages' => (int) ($messages['failed'] ?? 0) + (int) ($messages['rejected'] ?? 0),
            'trend' => $canView ? $this->trend($scope()) : [],
            'campaigns' => $canView ? $scope()->with('statistics')->orderByRaw("case status when 'processing' then 0 when 'paused' then 1 when 'scheduled' then 2 else 3 end")->latest('id')->limit(6)->get() : collect(),
            'pools' => $canView && $user->canAny(['create', 'manage settings']) ? ['Contact pools' => ContactPool::query()->count(), 'Contacts' => Contact::query()->whereHas('pool', fn (Builder $query) => $query->whereNull('deleted_at'))->count()] : [],
            'recentFailures' => $canView && $user->can('retry failed messages') ? CampaignMessage::query()->with('campaign:id,name,deleted_at')->whereIn('campaign_id', $scope()->select('campaigns.id'))->whereIn('status', [MessageStatus::Failed, MessageStatus::Rejected])->latest('updated_at')->limit(5)->get() : collect(),
            'companyPerformance' => $user->hasRole('Super Admin') ? $this->companyPerformance() : collect(),
            'systemCampaigns' => $user->hasRole('Super Admin') ? Campaign::withoutGlobalScope('company')->count() : null,
            'activity' => $user->can('view activity logs')
                ? ActivityLog::query()->latest('id')->limit(7)->get()
                : ActivityLog::query()->where('user_id', $user->id)->latest('id')->limit(7)->get(),
        ]);
    }

    /** System-wide company comparison for Super Admin only. */
    private function companyPerformance(): Collection
    {
        $campaigns = DB::table('campaigns')->whereNull('deleted_at')->selectRaw("company_id, count(*) campaigns, sum(status = 'processing') running, sum(status = 'completed') completed")->groupBy('company_id')->get()->keyBy('company_id');
        $contacts = DB::table('contacts')->selectRaw('company_id, count(*) contacts')->groupBy('company_id')->pluck('contacts', 'company_id');
        $messages = DB::table('campaign_messages')->join('campaigns', 'campaigns.id', '=', 'campaign_messages.campaign_id')
            ->selectRaw("campaigns.company_id, count(*) messages, sum(campaign_messages.status in ('delivered','read')) delivered, sum(campaign_messages.status in ('failed','rejected')) failed")
            ->groupBy('campaigns.company_id')->get()->keyBy('company_id');

        return Company::query()->where('is_active', true)->orderBy('name')->get(['id', 'name'])->map(function ($company) use ($campaigns, $contacts, $messages): array {
            $campaign = $campaigns->get($company->id);
            $message = $messages->get($company->id);

            return ['name' => $company->name, 'campaigns' => (int) ($campaign->campaigns ?? 0), 'running' => (int) ($campaign->running ?? 0), 'completed' => (int) ($campaign->completed ?? 0), 'contacts' => (int) ($contacts[$company->id] ?? 0), 'messages' => (int) ($message->messages ?? 0), 'delivered' => (int) ($message->delivered ?? 0), 'failed' => (int) ($message->failed ?? 0)];
        });
    }

    /** @return list<array{day: string, accepted: int, delivered: int, failed: int}> Last 14 days, including days without activity. */
    private function trend(Builder $campaigns): array
    {
        $since = now()->subDays(13)->startOfDay();
        $date = 'date(coalesce(accepted_at, last_attempt_at))';
        $rows = DB::table('campaign_messages')->whereIn('campaign_id', $campaigns->select('campaigns.id'))->where('last_attempt_at', '>=', $since)
            ->selectRaw("{$date} as day, status, count(*) as aggregate")->groupByRaw("{$date}, status")->get()->groupBy('day');

        return collect(range(0, 13))->map(function (int $offset) use ($since, $rows): array {
            $day = Carbon::parse($since)->addDays($offset);
            $counts = ($rows[$day->toDateString()] ?? collect())->pluck('aggregate', 'status')->all();
            $funnel = CampaignStatisticsService::funnel($counts);

            return ['day' => $day->format('d M'), 'accepted' => $funnel['accepted'], 'delivered' => $funnel['delivered'], 'failed' => (int) ($counts['failed'] ?? 0) + (int) ($counts['rejected'] ?? 0)];
        })->all();
    }
}
