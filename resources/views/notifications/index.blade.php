@extends('layouts.app')
@section('title', 'Notifications')
@section('content')
<x-page-header title="Notifications"><button type="button" class="btn btn-default" data-read-all>Mark all as read</button></x-page-header>
<section class="panel"><div class="filters" id="notificationFilters"><select class="form-select" name="state" aria-label="State"><option value="">All</option><option value="unread">Unread</option></select></div><table class="table" id="notificationsTable"><thead><tr><th>Notification</th><th>State</th><th>Received</th><th></th></tr></thead></table></section>
@endsection
@push('scripts')
<script>
    App.table('#notificationsTable', {
        url: '/notifications', filters: '#notificationFilters', search: 'Search', empty: 'No notifications.',
        columns: [
            { data: 'title', className: 'wrap', render: (title, row) => `<div class="d-flex gap-2"><span class="dot ${App.esc(row.severity)}"></span><div>${App.esc(title)}<span class="sub">${App.esc(row.body)}</span></div></div>` },
            { data: 'is_read', render: (read) => App.badge(read ? 'none' : 'sent', read ? 'Read' : 'Unread') },
            { data: 'created', sort: true, render: (created, row) => `${App.esc(created)}<span class="sub">${App.esc(row.ago)}</span>` },
            { render: (_, row) => App.menu([row.url && { href: row.url, label: 'Open', icon: 'arrow-up-right-from-square' }, ! row.is_read && { action: 'read', label: 'Mark as read', icon: 'check' }]) },
        ],
    });
    App.actions('#notificationsTable', { read: (row) => App.request('POST', '/notifications/read', { id: row.id }).done(() => App.reload('#notificationsTable')) });
</script>
@endpush
