@extends('layouts.app')
@section('title', 'Message logs')
@section('content')
<x-page-header title="Messages" text="Check whether each WhatsApp message was sent, delivered, read, or needs attention." />
<section class="panel">
    <div class="filters" id="logFilters"><select class="form-select" name="status" aria-label="Delivery status"><option value="">All message statuses</option>@foreach ($statuses as $status)<option value="{{ $status->value }}" @selected(request('status') === $status->value)>{{ \App\Support\Format::messageStatusLabel($status->value) }}</option>@endforeach</select><select class="form-select" name="campaign_id" aria-label="Campaign"><option value="">All campaigns</option>@foreach ($campaigns as $campaign)<option value="{{ $campaign->getRouteKey() }}" @selected(request('campaign_id') === $campaign->getRouteKey())>{{ $campaign->name }}</option>@endforeach</select></div>
    <table class="table" id="logsTable"><thead><tr><th>Contact</th><th>Message</th><th>Status</th><th>API response</th><th class="text-end">Attempts</th><th>Last attempt</th><th>Campaign</th><th></th></tr></thead></table>
</section>
<x-message-modal />
@endsection
@push('scripts')
<script>
    const columns = App.messageColumns(() => false);
    columns.splice(-1, 0, { data: 'campaign' });
    App.table('#logsTable', { url: '/messages', filters: '#logFilters', search: 'Search name, message ID or error', empty: 'No messages found.', columns });
    App.actions('#logsTable', { view: App.showMessage });
</script>
@endpush
