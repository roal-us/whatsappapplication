(function ($) {
    'use strict';

    const can = $('#poolsPanel').data();
    const count = (data, sort = false) => ({ data, sort, className: 'text-end num', render: App.number });
    App.table('#poolsTable', {
        url: '/pools', search: 'Search pools', empty: 'No contact pool found. Create one, then add or import contacts.',
        columns: [
            { data: 'name', sort: true, render: (name, row) => `<a href="${App.esc(row.url)}">${App.esc(name)}</a>${row.description ? `<span class="sub">${App.esc(row.description)}</span>` : ''}` },
            count('submitted_count'), count('contacts_count', true), count('invalid_count'), count('duplicate_count'), count('opted_in_count'), count('unsubscribed_count'),
            { data: 'created', sort: true, render: (created, row) => `${App.esc(created)}<span class="sub">${App.esc(row.creator)}</span>` },
            { render: (_, row) => App.menu([{ href: row.url, label: 'Open', icon: 'address-book' }, can.edit && { action: 'edit', label: 'Edit', icon: 'pen' }, can.delete && { action: 'remove', label: 'Delete', icon: 'trash-can', danger: true }]) },
        ],
    });
    $('#addPool').on('click', () => App.openForm('#poolModal', { title: 'New pool', action: '/pools' }));
    App.actions('#poolsTable', {
        edit: (row) => App.openForm('#poolModal', { title: 'Edit pool', action: `/pools/${App.routeId(row)}`, method: 'PUT', values: row }),
        remove: (row) => App.remove(`/pools/${App.routeId(row)}`, { title: `Delete ${row.name}?`, text: 'Its contacts can no longer be used. Campaign history is kept.', table: '#poolsTable' }),
    });
})(jQuery);
