@extends('layouts.app')
@section('title', 'Campaign')
@section('content')
@php($buttons = ['validate' => ['Validate', 'clipboard-check', 'default'], 'start' => ['Start campaign', 'play', 'primary'], 'pause' => ['Pause', 'pause', 'default'], 'resume' => ['Resume', 'play', 'primary'], 'retry' => ['Retry failed', 'rotate-right', 'default'], 'cancel' => ['Cancel', 'ban', 'default text-danger']])
<x-page-header :title="$campaign->name" :text="$campaign->description">
    <a class="btn btn-default" href="{{ route('campaigns.edit', $campaign) }}" data-show="edit" @if(! $actions['edit']) hidden @endif><i class="fa-solid fa-pen"></i>Edit</a>
    @can('view reports')@if ($campaign->started_at)<a class="btn btn-default" href="{{ route('reports.index', ['campaign_id' => $campaign->getRouteKey()]) }}"><i class="fa-solid fa-chart-column"></i>Report</a>@endif @endcan
    @foreach ($buttons as $action => [$label, $icon, $style])<button type="button" class="btn btn-{{ $style }}" data-run="{{ $action }}" data-show="{{ $action }}" @if(! $actions[$action]) hidden @endif><i class="fa-solid fa-{{ $icon }}"></i>{{ $label }}</button>@endforeach
</x-page-header>
<div id="campaign" data-id="{{ $campaign->getRouteKey() }}" data-started="{{ (int) ($campaign->started_at !== null) }}">
    <section class="panel"><div class="panel-body">
        <div class="d-flex flex-wrap align-items-center gap-3 mb-2"><span id="statusBadge"><x-status :value="$campaign->status->value" /></span><span class="muted" id="progressNote"></span><strong class="num ms-auto" id="progressPercent">0%</strong></div>
        <div class="meter" role="progressbar" aria-label="Campaign progress" aria-valuemin="0" aria-valuemax="100"><span id="progressBar" style="width: 0"></span></div>
        <div class="note warn mt-3" id="statusReason" hidden><i class="fa-solid fa-circle-info"></i><div></div></div>
    </div></section>
    <dl class="stats">
        @foreach (['total' => 'Recipients', 'eligible' => 'Eligible', 'excluded' => 'Excluded', 'remaining' => 'Remaining', 'pending' => 'Pending', 'queued' => 'Queued', 'processing' => 'Processing', 'uncertain' => 'Checking outcome'] as $key => $label)<div class="stat"><dt>{{ $label }}</dt><dd data-count="{{ $key }}">–</dd></div>@endforeach
        @foreach (['accepted' => 'Accepted by API', 'sent' => 'Sent', 'delivered' => 'Delivered', 'read' => 'Read'] as $key => $label)<div class="stat"><dt>{{ $label }}</dt><dd data-funnel="{{ $key }}">–</dd></div>@endforeach
        @foreach (['failed' => 'Failed', 'rejected' => 'Rejected', 'cancelled' => 'Cancelled'] as $key => $label)<div class="stat"><dt>{{ $label }}</dt><dd data-count="{{ $key }}">–</dd></div>@endforeach
        <div class="stat retry-stat" id="nextRetryStat" hidden><dt><i class="fa-solid fa-clock"></i> WaAPI limit</dt><dd id="nextRetryAt">–</dd></div>
    </dl>
    <ul class="nav nav-tabs" role="tablist">
        <li><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#activityTab" type="button">Messages</button></li>
        <li><button class="nav-link" data-bs-toggle="tab" data-bs-target="#overviewTab" type="button">Overview</button></li>
        <li><button class="nav-link" data-bs-toggle="tab" data-bs-target="#excludedTab" type="button">Excluded contacts</button></li>
    </ul>
    <div class="tab-content">
        <div class="tab-pane active" id="activityTab"><section class="panel">
            <div class="message-status-tabs" aria-label="Filter messages by status">
                @foreach (['' => 'All', 'waiting' => 'Waiting', 'queued' => 'Queued', 'sent_plus' => 'Sent / Delivered / Read', 'unsent' => 'Not sent'] as $value => $label)
                    <button type="button" class="message-status-tab {{ $value === '' ? 'active' : '' }}" aria-pressed="{{ $value === '' ? 'true' : 'false' }}" data-message-status="{{ $value }}">{{ $label }} <span class="num" data-status-count="{{ $value ?: 'all' }}">0</span></button>
                @endforeach
            </div>
            <div class="delivery-filters" role="group" aria-label="Filter by current delivery status" hidden>
                <button type="button" class="status" data-delivery="sent_plus" aria-pressed="true">All <span class="num" data-status-count="sent_plus">0</span></button>
                @foreach (['sent' => 'Sent', 'delivered' => 'Delivered', 'read' => 'Read'] as $status => $label)
                    <button type="button" class="status {{ $status }}" data-delivery="{{ $status }}" aria-pressed="false">{{ $label }} <span class="num" data-count="{{ $status }}">0</span></button>
                @endforeach
            </div>
            <div id="messageFilters" hidden><input type="hidden" name="status" value=""></div>
            <table class="table" id="messagesTable"><thead><tr><th>Contact</th><th>Message</th><th>Status</th><th>API response</th><th class="text-end">Attempts</th><th>Attempt timing</th><th></th></tr></thead></table>
        </section></div>
        <div class="tab-pane" id="overviewTab"><div class="row g-3 row-fill">
            <div class="col-lg-6"><section class="panel"><div class="panel-head"><div><h2>Delivery steps</h2><p>Accepted by the API does not mean delivered</p></div></div><div class="panel-body"><div class="chart-box short"><canvas id="funnelChart" role="img" aria-label="Messages accepted, sent, delivered and read"></canvas></div></div></section></div>
            <div class="col-lg-6"><section class="panel"><div class="panel-head"><h2>Configuration</h2></div><div class="panel-body"><dl class="kv">
                <dt>Type</dt><dd>{{ $campaign->type === 'marketing' ? 'Marketing (opt-in required)' : 'Service information' }}</dd>
                <dt>Connector</dt><dd>{{ $campaign->connector?->name ?? 'Not chosen' }}</dd>
                <dt>WhatsApp instance</dt><dd>{{ $campaign->instance?->name ?? 'Not chosen' }} @if ($campaign->instance)<x-status :value="$campaign->instance->status->value" />@endif</dd>
                <dt>Contact pool</dt><dd>{{ $campaign->pool?->name ?? 'Not chosen' }}</dd>
                <dt>Template</dt><dd>{{ $campaign->template?->name ?? 'Not chosen' }}</dd>
                <dt>Scheduled</dt><dd>{{ \App\Support\Format::dateTime($campaign->scheduled_at) ?? 'No' }}</dd>
                <dt>Started</dt><dd id="startedAt">–</dd><dt>Last activity</dt><dd id="lastActivity">–</dd><dt>Finished</dt><dd id="completedAt">–</dd>
                <dt>Assigned to</dt><dd>{{ $campaign->assignees->pluck('name')->join(', ') ?: 'Nobody' }}</dd>
                <dt>Created</dt><dd>{{ $campaign->creator?->name }}, {{ \App\Support\Format::dateTime($campaign->created_at) }}</dd>
            </dl></div></section></div>
            @if ($campaign->messageBody() !== '')<div class="col-12"><section class="panel"><div class="panel-head"><h2>Message</h2></div><div class="panel-body"><div class="bubble">{{ $campaign->messageBody() }}</div></div></section></div>@endif
        </div></div>
        <div class="tab-pane" id="excludedTab"><section class="panel"><table class="table" id="excludedTable"><thead><tr><th>Contact</th><th>Phone</th><th>Reason</th><th>Detail</th></tr></thead></table></section></div>
    </div>
</div>
<x-message-modal />
@endsection
@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.5.1/dist/chart.umd.min.js"></script>
<script src="{{ asset('js/charts.js') }}"></script>
<script src="{{ asset('js/campaign-actions.js') }}"></script>
<script src="{{ asset('js/campaign-monitor.js') }}?v={{ filemtime(public_path('js/campaign-monitor.js')) }}"></script>
@endpush
