@extends('layouts.app')
@section('title', 'Dashboard')
@section('content')
<x-page-header :title="$isCompanyAdmin ? 'Company dashboard' : 'Good '.(now()->hour < 12 ? 'morning' : (now()->hour < 17 ? 'afternoon' : 'evening')).', '.auth()->user()->name" :text="$isCompanyAdmin ? 'Campaign, contact and WhatsApp activity for your company.' : 'Campaign performance and the items that need your attention.'">
        @if(!$isCompanyAdmin) @can('view reports')<a class="btn btn-default" href="{{ route('reports.index') }}"><i class="fa-solid fa-chart-column"></i>Reports</a>@endcan @endif
    @can('create')<a class="btn btn-primary" href="{{ route('campaigns.create') }}"><i class="fa-solid fa-plus"></i>New campaign</a>@endcan
</x-page-header>

@if ($canView)
    <x-stats :items="$campaignCounts" />

    <div class="dashboard-actions" aria-label="Quick actions">
        @can('create')<a href="{{ route('campaigns.create') }}"><i class="fa-solid fa-bullhorn"></i><span><strong>Create campaign</strong><small>Choose audience and message</small></span></a>@endcan
        @can('create')<a href="{{ route('pools.index') }}"><i class="fa-solid fa-address-book"></i><span><strong>Contacts</strong><small>{{ number_format($pools['Contacts'] ?? 0) }} in this workspace</small></span></a>@endcan
        @canany(['manage connectors', 'manage instances'])<a href="{{ route('connectors.index') }}"><i class="fa-brands fa-whatsapp"></i><span><strong>WhatsApp connection</strong><small>API keys and instances</small></span></a>@endcanany
    </div>

    @if($companyPerformance->isNotEmpty())
        <section class="panel system-overview">
            <div class="panel-head"><div><h2>System overview</h2><p>{{ number_format($systemCampaigns) }} campaigns across {{ $companyPerformance->count() }} companies</p></div><a href="{{ route('administration.companies.index') }}">Manage companies</a></div>
            <div class="table-scroll"><table class="table compact"><thead><tr><th>Company</th><th class="text-end">Campaigns</th><th class="text-end">Running</th><th class="text-end">Contacts</th><th class="text-end">Delivered</th><th class="text-end">Failed</th></tr></thead><tbody>@foreach($companyPerformance as $row)<tr><td><strong>{{ $row['name'] }}</strong></td>@foreach(['campaigns','running','contacts','delivered','failed'] as $key)<td class="text-end num">{{ number_format($row[$key]) }}</td>@endforeach</tr>@endforeach</tbody></table></div>
        </section>
    @endif

    <div class="row g-3 row-fill">
        <div class="col-xl-7"><section class="panel">
            <div class="panel-head"><div><h2>Delivery activity</h2><p>Last 14 days</p></div><a href="{{ route('messages.index') }}">All messages</a></div>
            <div class="panel-body">
                @if (collect($trend)->sum('accepted') + collect($trend)->sum('failed') > 0)<div class="chart-box short"><canvas id="trendChart"></canvas></div>
                @else<div class="empty compact-empty"><i class="fa-solid fa-chart-line"></i><strong>No delivery activity yet</strong><span>Start a campaign to see delivery performance here.</span></div>@endif
            </div>
        </section></div>
        <div class="col-xl-5"><section class="panel">
            <div class="panel-head"><div><h2>Delivery summary</h2><p>{{ number_format($messageTotal) }} messages</p></div></div>
            <div class="panel-body delivery-grid">
                @foreach (['Accepted' => $funnel['accepted'], 'Sent' => $funnel['sent'], 'Delivered' => $funnel['delivered'], 'Read' => $funnel['read'], 'Failed' => $failedMessages] as $label => $count)<div><span>{{ $label }}</span><strong class="num">{{ number_format($count) }}</strong></div>@endforeach
            </div>
        </section></div>
    </div>

    <section class="panel">
        <div class="panel-head"><div><h2>{{ $campaignsTitle }}</h2><p>Most recent and currently active campaigns</p></div><a href="{{ route('campaigns.index') }}">View all campaigns</a></div>
        @if ($campaigns->isEmpty())<div class="empty compact-empty"><i class="fa-solid fa-bullhorn"></i><strong>No campaigns yet</strong><span>Create a campaign when your contact pool and WhatsApp connection are ready.</span></div>
        @else<div class="table-scroll"><table class="table"><thead><tr><th>Campaign</th><th>Status</th><th>Progress</th><th class="text-end">Eligible</th><th class="text-end">Delivered</th><th class="text-end">Failed</th></tr></thead><tbody>
            @foreach ($campaigns as $campaign) @php($stat = $campaign->statistics) @php($done = $stat ? max(0, $stat->eligible - $stat->pending - $stat->queued - $stat->processing - $stat->uncertain) : 0)
            <tr><td><a href="{{ route('campaigns.show', $campaign) }}"><strong>{{ $campaign->name }}</strong></a></td><td><x-status :value="$campaign->status->value" /></td><td><div class="progress-line"><div class="meter"><span style="width:{{ \App\Support\Format::percent($done, (int)$stat?->eligible) }}%"></span></div><span class="num small-text muted">{{ \App\Support\Format::percent($done, (int)$stat?->eligible) }}%</span></div></td><td class="text-end num">{{ number_format((int)$stat?->eligible) }}</td><td class="text-end num">{{ number_format(\App\Services\CampaignStatisticsService::funnel($stat)['delivered']) }}</td><td class="text-end num">{{ number_format((int)$stat?->failed + (int)$stat?->rejected) }}</td></tr>
            @endforeach
        </tbody></table></div>@endif
    </section>

    @if($recentFailures->isNotEmpty() || $activity->isNotEmpty())
    <div class="row g-3 row-fill">
        @if($recentFailures->isNotEmpty())<div class="col-lg-6"><section class="panel"><div class="panel-head"><h2>Needs attention</h2><a href="{{ route('messages.index', ['status'=>'failed']) }}">Failed messages</a></div><ul class="list-rows">@foreach($recentFailures as $message)<li><div class="grow"><div class="truncate">{{ $message->campaign->name }}</div><div class="small-text muted truncate">{{ $message->error_message }}</div></div><x-status :value="$message->status->value" /></li>@endforeach</ul></section></div>@endif
        @if($activity->isNotEmpty())<div class="col-lg-6"><section class="panel"><div class="panel-head"><h2>Recent activity</h2>@can('view activity logs')<a href="{{ route('activity.index') }}">View all</a>@endcan</div><ul class="list-rows">@foreach($activity->take(5) as $entry)<li><div class="grow"><div class="truncate">{{ $entry->description }}</div><div class="small-text muted">{{ $entry->user_name }} · {{ $entry->created_at->diffForHumans() }}</div></div></li>@endforeach</ul></section></div>@endif
    </div>
    @endif
@else
    <div class="panel"><div class="empty"><i class="fa-solid fa-lock"></i>Your account has no campaign access. Ask an administrator to assign a role.</div></div>
@endif
@endsection
@push('scripts')
@if(collect($trend)->sum('accepted') + collect($trend)->sum('failed') > 0)<script src="https://cdn.jsdelivr.net/npm/chart.js@4.5.1/dist/chart.umd.min.js"></script><script src="{{ asset('js/charts.js') }}"></script><script>const trend=@json($trend),pick=(key)=>trend.map(day=>day[key]);App.lineChart('trendChart',pick('day'),[{label:'Accepted',data:pick('accepted')},{label:'Delivered',data:pick('delivered')},{label:'Failed',data:pick('failed')}]);</script>@endif
@endpush
