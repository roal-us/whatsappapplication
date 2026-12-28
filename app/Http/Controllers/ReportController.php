<?php

namespace App\Http\Controllers;

use App\Enums\CampaignStatus;
use App\Enums\MessageStatus;
use App\Models\Campaign;
use App\Models\CampaignMessage;
use App\Models\Company;
use App\Models\Connector;
use App\Models\ContactPool;
use App\Models\User;
use App\Services\CampaignStatisticsService;
use App\Support\Format;
use App\Support\OpaqueId;
use App\Support\Spreadsheet;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    private const GROUPS = [
        'campaigns' => ['campaigns.id', 'campaigns.name'],
        'pools' => ['contact_pools.id', 'contact_pools.name'],
        'connectors' => ['connectors.id', 'connectors.name'],
        'companies' => ['companies.id', 'companies.name'],
    ];

    public function index(Request $request): View
    {
        $user = $request->user();

        return view('reports.index', [
            'campaigns' => Campaign::query()->visibleTo($user)->whereNotNull('started_at')->latest('id')->limit(300)->get(['id', 'name']),
            'pools' => ContactPool::query()->orderBy('name')->get(['id', 'name']),
            'connectors' => Connector::query()->orderBy('name')->get(['id', 'name']),
            'users' => User::query()->when(! $user->hasRole('Super Admin'), fn ($query) => $query->whereHas('companies', fn ($query) => $query->whereKey($user->activeCompanyId())))->orderBy('name')->get(['id', 'name']),
            'campaignStatuses' => CampaignStatus::cases(),
            'messageStatuses' => MessageStatus::cases(),
            'companies' => $user->hasRole('Super Admin') ? Company::query()->orderBy('name')->get(['id', 'name']) : collect(),
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $query = $this->filtered($request);
        $counts = $this->statusCounts(clone $query);

        return response()->json(['data' => [
            'totals' => $this->row($counts),
            'campaigns_created' => $this->createdCampaignCount($request),
            'statuses' => $counts,
            'trend' => $this->trend(clone $query),
            'campaigns' => $this->grouped(clone $query, 'campaigns')->take(100)->values(),
            'pools' => $this->grouped(clone $query, 'pools')->values(),
            'connectors' => $this->grouped(clone $query, 'connectors')->values(),
            'companies' => $request->user()->hasRole('Super Admin') ? $this->grouped(clone $query, 'companies')->values() : collect(),
        ]]);
    }

    public function export(Request $request): StreamedResponse
    {
        $group = $request->validate(['group' => ['nullable', Rule::in(array_keys(self::GROUPS))], 'format' => ['nullable', Rule::in(['csv', 'xlsx'])]])['group'] ?? 'campaigns';
        $rows = $this->grouped($this->filtered($request), $group)->map(fn (array $row) => [$row['name'], $row['total'], $row['accepted'], $row['sent'], $row['delivered'], $row['read'], $row['failed'], $row['delivery_rate'], $row['read_rate'], $row['failure_rate']]);

        return Spreadsheet::download("report-{$group}-".now()->format('Ymd'), $request->input('format', 'csv'), [ucfirst(rtrim($group, 's')), 'Messages', 'Accepted', 'Sent', 'Delivered', 'Read', 'Failed', 'Delivery rate %', 'Read rate %', 'Failure rate %'], $rows);
    }

    private function filtered(Request $request): Builder
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from'],
            'campaign_id' => ['nullable', 'string'], 'contact_pool_id' => ['nullable', 'string'], 'connector_id' => ['nullable', 'string'], 'company_id' => ['nullable', 'string'], 'created_by' => ['nullable', 'string'],
            'scope' => ['nullable', Rule::in(['workspace', 'system'])],
            'campaign_status' => ['nullable', Rule::enum(CampaignStatus::class)], 'message_status' => ['nullable', Rule::enum(MessageStatus::class)],
        ]);
        foreach (['campaign_id' => 'campaigns', 'contact_pool_id' => 'contact_pools', 'connector_id' => 'connectors', 'company_id' => 'companies', 'created_by' => 'users'] as $filter => $scope) {
            if (filled($filters[$filter] ?? null)) {
                $filters[$filter] = OpaqueId::decodeOrLegacy($filters[$filter], $scope) ?? abort(404);
            }
        }
        $day = fn (string $date) => Carbon::parse($date, Format::timezone())->startOfDay();

        $campaignScope = $request->user()->hasRole('Super Admin') && ($filters['scope'] ?? null) === 'system'
            ? Campaign::withoutGlobalScope('company')
            : Campaign::query()->visibleTo($request->user());

        return CampaignMessage::query()
            ->join('campaigns', 'campaigns.id', '=', 'campaign_messages.campaign_id')
            ->whereIn('campaign_messages.campaign_id', $campaignScope->select('campaigns.id'))
            ->when($filters['from'] ?? null, fn ($query, $date) => $query->where('campaign_messages.created_at', '>=', $day($date)->setTimezone(config('app.timezone'))))
            ->when($filters['to'] ?? null, fn ($query, $date) => $query->where('campaign_messages.created_at', '<', $day($date)->addDay()->setTimezone(config('app.timezone'))))
            ->when($filters['campaign_id'] ?? null, fn ($query, $id) => $query->where('campaign_messages.campaign_id', $id))
            ->when($filters['contact_pool_id'] ?? null, fn ($query, $id) => $query->where('campaigns.contact_pool_id', $id))
            ->when($filters['connector_id'] ?? null, fn ($query, $id) => $query->where('campaign_messages.connector_id', $id))
            ->when($filters['company_id'] ?? null, fn ($query, $id) => $query->where('campaigns.company_id', $id))
            ->when($filters['created_by'] ?? null, fn ($query, $id) => $query->where('campaigns.created_by', $id))
            ->when($filters['campaign_status'] ?? null, fn ($query, $status) => $query->where('campaigns.status', $status))
            ->when($filters['message_status'] ?? null, fn ($query, $status) => $query->where('campaign_messages.status', $status));
    }

    /** @return array<string, int> */
    private function statusCounts(Builder $query): array
    {
        return $query->toBase()->selectRaw('campaign_messages.status, count(*) as aggregate')->groupBy('campaign_messages.status')->pluck('aggregate', 'status')->map(fn ($count) => (int) $count)->all();
    }

    /** @return Collection<int, array<string, mixed>> */
    private function grouped(Builder $query, string $group): Collection
    {
        [$id, $name] = self::GROUPS[$group];
        if ($group === 'pools') {
            $query->join('contact_pools', 'contact_pools.id', '=', 'campaigns.contact_pool_id');
        } elseif ($group === 'connectors') {
            $query->join('connectors', 'connectors.id', '=', 'campaign_messages.connector_id');
        } elseif ($group === 'companies') {
            $query->join('companies', 'companies.id', '=', 'campaigns.company_id');
        }

        return $query->toBase()->selectRaw("{$id} as id, {$name} as name, campaign_messages.status as status, count(*) as aggregate")->groupBy($id, $name, 'campaign_messages.status')->get()
            ->groupBy('id')->sortKeysDesc()
            ->map(fn (Collection $rows) => ['id' => $rows->first()->id, 'route_id' => OpaqueId::encode($rows->first()->id, match ($group) { 'campaigns' => 'campaigns', 'pools' => 'contact_pools', 'connectors' => 'connectors', 'companies' => 'companies' }), 'name' => $rows->first()->name, ...$this->row($rows->pluck('aggregate', 'status')->all())]);
    }

    private function createdCampaignCount(Request $request): int
    {
        $system = $request->user()->hasRole('Super Admin') && $request->input('scope') === 'system';
        $query = $system ? Campaign::withoutGlobalScope('company') : Campaign::query()->visibleTo($request->user());

        $companyId = OpaqueId::decodeOrLegacy($request->input('company_id'), 'companies');
        $creatorId = OpaqueId::decodeOrLegacy($request->input('created_by'), 'users');

        return $query
            ->when($request->input('from'), fn ($query, $date) => $query->whereDate('created_at', '>=', $date))
            ->when($request->input('to'), fn ($query, $date) => $query->whereDate('created_at', '<=', $date))
            ->when($companyId, fn ($query, $id) => $query->where('company_id', $id))
            ->when($creatorId, fn ($query, $id) => $query->where('created_by', $id))
            ->when($request->input('campaign_status'), fn ($query, $status) => $query->where('status', $status))
            ->count();
    }

    /**
     * Rates use messages WhatsApp really sent as the base; API acceptance alone never counts as sent or delivered.
     *
     * @param  array<string, int>  $counts
     * @return array<string, int|float>
     */
    private function row(array $counts): array
    {
        $funnel = CampaignStatisticsService::funnel($counts);
        $failed = (int) ($counts['failed'] ?? 0) + (int) ($counts['rejected'] ?? 0);

        return [
            'total' => (int) array_sum($counts), ...$funnel, 'failed' => $failed,
            'delivery_rate' => Format::percent($funnel['delivered'], $funnel['sent']),
            'read_rate' => Format::percent($funnel['read'], $funnel['delivered']),
            'failure_rate' => Format::percent($failed, $funnel['accepted'] + $failed),
        ];
    }

    /** @return Collection<int, array<string, mixed>> */
    private function trend(Builder $query): Collection
    {
        $date = 'date(coalesce(campaign_messages.accepted_at, campaign_messages.last_attempt_at))';

        return $query->toBase()->whereNotNull('campaign_messages.last_attempt_at')->selectRaw("{$date} as day, campaign_messages.status as status, count(*) as aggregate")->groupByRaw("{$date}, campaign_messages.status")->get()
            ->groupBy('day')->sortKeys()->take(-90)
            ->map(fn (Collection $rows, string $day) => ['day' => Carbon::parse($day)->format('d M'), ...$this->row($rows->pluck('aggregate', 'status')->all())])->values();
    }
}
