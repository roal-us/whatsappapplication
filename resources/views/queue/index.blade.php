@extends('layouts.app')
@section('title', 'Queue')
@section('content')
<x-page-header title="Queue" text="Background jobs and the workers that process them." />
<div class="note bad mb-3" id="workerWarning" hidden><i class="fa-solid fa-triangle-exclamation"></i><div>No queue worker is running. Imports and campaigns wait until one is started, see QUEUE_CONFIGURATION.md.</div></div>
<dl class="stats">@foreach (['total' => 'Total jobs', 'pending' => 'Pending', 'processing' => 'Processing', 'delayed' => 'Delayed', 'completed' => 'Completed (24 h)', 'failed' => 'Failed', 'workers' => 'Active workers', 'average_ms' => 'Average time', 'waiting_seconds' => 'Longest wait', 'last_success' => 'Last success'] as $key => $label)<div class="stat"><dt>{{ $label }}</dt><dd data-queue="{{ $key }}">–</dd></div>@endforeach</dl>
<div class="row g-3 row-fill">
    <div class="col-lg-8"><section class="panel"><div class="panel-head"><h2>Workers</h2></div><div class="table-scroll"><table class="table"><thead><tr><th>Worker</th><th>Company</th><th>Current job</th><th>Started</th><th>Last heartbeat</th></tr></thead><tbody id="workers"></tbody></table></div></section></div>
    <div class="col-lg-4"><section class="panel"><div class="panel-head"><h2>Jobs per queue</h2></div><ul class="list-rows" id="queues"></ul></section></div>
</div>
<section class="panel"><div class="panel-head"><h2>Failed jobs</h2><div class="d-flex gap-2"><button type="button" class="btn btn-sm btn-default" id="retryAll">Retry all</button><button type="button" class="btn btn-sm btn-default text-danger" id="clearFailed">Clear list</button></div></div><div class="table-scroll"><table class="table"><thead><tr><th>Job</th><th>Queue</th><th>Error</th><th>Failed</th><th></th></tr></thead><tbody id="failedJobs"></tbody></table></div></section>
<section class="panel"><div class="panel-head"><div><h2>History by company</h2><p>Kept for 7 days</p></div><div class="filters" id="queueHistoryFilters"><select class="form-select" name="company_id"><option value="">All companies and system jobs</option>@foreach($companies as $company)<option value="{{ $company->getRouteKey() }}">{{ $company->name }}</option>@endforeach</select></div></div><table class="table" id="historyTable"><thead><tr><th>Job</th><th>Company</th><th>Queue</th><th>Status</th><th class="text-end">Duration</th><th>Error</th><th>Finished</th></tr></thead></table></section>
@endsection
@push('scripts')<script src="{{ asset('js/queue.js') }}"></script>@endpush
