(function ($) {
    'use strict';

    const count = (data) => ({ data, className: 'text-end num', render: App.number });
    const reports = $('#campaignsTable').data('reports');
    const run = (action) => (row) => App.campaignAction(action, App.routeId(row), () => App.reload('#campaignsTable'));
    App.table('#campaignsTable', {
        url: '/campaigns', filters: '#campaignFilters', search: 'Search campaigns', empty: 'No campaign found.',
        columns: [
            { data: 'id', sort: true, className: 'num' },
            { data: 'name', sort: true, render: (name, row) => `<a href="${App.esc(row.url)}">${App.esc(name)}</a>` },
            { data: 'status', sort: true, render: (status, row) => `${App.badge(status)}${status === 'scheduled' ? `<span class="sub">${App.esc(row.scheduled)}</span>` : ''}` },
            { data: 'pool', render: (pool, row) => `${App.esc(pool || 'No pool')}<span class="sub">${App.esc(row.template || 'No template')}</span>` },
            count('total'), count('eligible'), count('excluded'), count('pending'), count('queued'), count('sent'), count('delivered'), count('read'), count('failed'),
            { data: 'created', sort: true },
            { render: (_, row) => App.menu([
                { href: row.url, label: 'View', icon: 'eye' },
                row.actions.edit && { href: `${row.url}/edit`, label: 'Edit', icon: 'pen' },
                row.actions.validate && { action: 'validate', label: 'Validate', icon: 'clipboard-check' },
                row.actions.start && { action: 'start', label: 'Start campaign', icon: 'play' },
                row.actions.pause && { action: 'pause', label: 'Pause', icon: 'pause' },
                row.actions.resume && { action: 'resume', label: 'Resume', icon: 'play' },
                row.actions.retry && row.failed > 0 && { action: 'retry', label: 'Retry failed', icon: 'rotate-right' },
                reports && row.total > 0 && { href: App.url(`/reports?campaign_id=${App.routeId(row)}`), label: 'Report', icon: 'chart-column' },
                row.actions.cancel && { action: 'cancel', label: 'Cancel', icon: 'ban', danger: true },
                row.actions.delete && { action: 'remove', label: 'Delete draft', icon: 'trash-can', danger: true },
            ]) },
        ],
    });
    App.actions('#campaignsTable', {
        ...Object.fromEntries(['validate', 'start', 'pause', 'resume', 'cancel', 'retry'].map((action) => [action, run(action)])),
        remove: (row) => App.remove(`/campaigns/${App.routeId(row)}`, { title: 'Delete this draft?', table: '#campaignsTable' }),
    });
})(jQuery);
