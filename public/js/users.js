(function ($) {
    'use strict';

    const base = '/administration/users';
    const page = $('#usersTable').data();
    App.table('#usersTable', {
        url: base, filters: '#userFilters', search: 'Search name or email', empty: 'No user found.',
        columns: [
            { data: 'name', sort: true, render: (name, row) => `<div class="d-flex align-items-center gap-2"><span class="avatar">${App.esc(name.charAt(0).toUpperCase())}</span><div>${App.esc(name)}<span class="sub">${App.esc(row.email)}</span></div></div>` },
            { data: 'role', render: (role) => App.esc(role || 'No role') },
            { data: 'companies', render: (companies) => App.esc(companies || 'No company') },
            { data: 'is_active', sort: true, render: (active) => App.badge(active ? 'active' : 'inactive') },
            { data: 'last_login', sort: true, render: (login) => App.esc(login || 'Never') },
            { render: (_, row) => App.menu([
                { action: 'edit', label: 'Edit', icon: 'pen' }, { action: 'password', label: 'Reset password', icon: 'key' },
                page.activity && { href: App.url(`/activity?user_id=${App.routeId(row)}`), label: 'Activity history', icon: 'clock-rotate-left' },
                row.id !== page.self && { action: 'toggle', label: row.is_active ? 'Deactivate' : 'Activate', icon: 'power-off' },
                row.id !== page.self && { action: 'remove', label: 'Delete', icon: 'trash-can', danger: true },
            ]) },
        ],
    });
    $('#userModal form').on('form:opened', (event, values) => $('.password-field').prop('hidden', Boolean(values.id)).find('input').prop('disabled', Boolean(values.id)));
    $('#addUser').on('click', () => App.openForm('#userModal', { title: 'Add user', action: base }));
    App.actions('#usersTable', {
        edit: (row) => App.request('GET', `${base}/${App.routeId(row)}`).done(({ data }) => App.openForm('#userModal', { title: 'Edit user', action: `${base}/${App.routeId(row)}`, method: 'PUT', values: data })),
        password: (row) => App.openForm('#passwordModal', { title: `Reset password for ${row.name}`, action: `${base}/${App.routeId(row)}/password`, method: 'PUT' }),
        async toggle(row) {
            if (row.is_active && ! await App.confirm({ title: `Deactivate ${row.name}?`, text: 'This person is signed out and can no longer sign in.', confirm: 'Deactivate', danger: true })) return;
            App.request('PATCH', `${base}/${App.routeId(row)}/status`, { is_active: ! row.is_active }).done((response) => { App.toast(response.message); App.reload('#usersTable'); });
        },
        remove: (row) => App.remove(`${base}/${App.routeId(row)}`, { title: `Delete ${row.name}?`, text: 'The account loses access. Its history is kept.', table: '#usersTable' }),
    });
})(jQuery);
