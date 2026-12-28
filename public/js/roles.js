(function ($) {
    'use strict';

    const base = '/administration/roles';
    App.table('#rolesTable', {
        url: base, search: 'Search roles',
        columns: [
            { data: 'name', sort: true, render: (name, row) => `${App.esc(name)} ${row.is_system ? '<span class="chip">Built in</span>' : ''}` },
            { data: 'users_count', sort: true, className: 'text-end num' }, { data: 'permissions_count', sort: true, className: 'text-end num' },
            { render: (_, row) => App.menu([row.name !== 'Super Admin' && { action: 'edit', label: 'Edit', icon: 'pen' }, ! row.is_system && { action: 'remove', label: 'Delete', icon: 'trash-can', danger: true }]) },
        ],
    });
    $('#roleModal form').on('form:opened', (event, values) => $('#roleName').prop('readonly', Boolean(values.is_system)));
    $('#addRole').on('click', () => App.openForm('#roleModal', { title: 'Add role', action: base }));
    App.actions('#rolesTable', {
        edit: (row) => App.request('GET', `${base}/${App.routeId(row)}`).done(({ data }) => App.openForm('#roleModal', { title: `Edit ${row.name}`, action: `${base}/${App.routeId(row)}`, method: 'PUT', values: { ...data, is_system: row.is_system } })),
        remove: (row) => App.remove(`${base}/${App.routeId(row)}`, { title: `Delete ${row.name}?`, table: '#rolesTable' }),
    });
})(jQuery);
