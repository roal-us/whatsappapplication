@extends('layouts.app')
@section('title', 'Activity log')
@section('content')
<x-page-header title="Activity log" text="Who changed what, and when. Passwords and keys are never recorded." />
<section class="panel">
    <div class="filters" id="activityFilters"><select class="form-select" name="user_id" aria-label="User"><option value="">All users</option>@foreach ($users as $person)<option value="{{ $person->getRouteKey() }}" @selected(request('user_id') === $person->getRouteKey())>{{ $person->name }}</option>@endforeach</select><select class="form-select" name="module" aria-label="Module"><option value="">All modules</option>@foreach ($modules as $module)<option value="{{ $module }}">{{ ucfirst($module) }}</option>@endforeach</select></div>
    <table class="table" id="activityTable"><thead><tr><th>Time</th><th>User</th><th>Module</th><th>Action</th><th>Description</th><th>IP address</th></tr></thead></table>
</section>
@endsection
@push('scripts')
<script>
    const changes = (data) => data ? `<span class="sub">${App.esc(Object.entries(data).map(([key, value]) => `${App.label(key)}: ${Array.isArray(value) ? value.join(', ') : value ?? 'empty'}`).join(' · '))}</span>` : '';
    App.table('#activityTable', { url: '/activity', filters: '#activityFilters', search: 'Search activity', empty: 'No activity found.', columns: [
        { data: 'created', sort: true }, { data: 'user', sort: true }, { data: 'module', sort: true, render: (module) => App.esc(App.label(module)) }, { data: 'action', sort: true, render: (action) => App.esc(App.label(action)) },
        { data: 'description', className: 'wrap', render: (text, row) => App.esc(text) + changes(row.changes) }, { data: 'ip', className: 'num' },
    ] });
</script>
@endpush
