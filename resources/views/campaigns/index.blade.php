@extends('layouts.app')
@section('title', 'Campaigns')
@section('content')
<x-page-header title="Campaigns" text="Plan, start and follow your WhatsApp campaigns.">
    @can('create')<a class="btn btn-primary" href="{{ route('campaigns.create') }}"><i class="fa-solid fa-plus"></i>New campaign</a>@endcan
</x-page-header>
<section class="panel">
    <div class="filters" id="campaignFilters"><select class="form-select" name="status" aria-label="Status"><option value="">All statuses</option>@foreach ($statuses as $status)<option value="{{ $status->value }}">{{ ucfirst($status->value) }}</option>@endforeach</select></div>
    <table class="table" id="campaignsTable" data-reports="{{ (int) auth()->user()->can('view reports') }}"><thead><tr><th>ID</th><th>Campaign</th><th>Status</th><th>Pool and template</th><th class="text-end">Total</th><th class="text-end">Eligible</th><th class="text-end">Excluded</th><th class="text-end">Pending</th><th class="text-end">Queued</th><th class="text-end">Sent</th><th class="text-end">Delivered</th><th class="text-end">Read</th><th class="text-end">Failed</th><th>Created</th><th></th></tr></thead></table>
</section>
@endsection
@push('scripts')<script src="{{ asset('js/campaign-actions.js') }}"></script><script src="{{ asset('js/campaigns.js') }}"></script>@endpush
