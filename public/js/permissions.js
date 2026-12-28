(function ($) {
    'use strict';

    const base = '/administration/permissions';
    App.table('#permissionsTable', {
        url: base, search: 'Search permissions',
        columns: [{ data: 'name', sort: true, render: (name) => App.esc(App.label(name)) }, { data: 'roles_count', sort: true, className: 'text-end num' }, { render: (_, row) => row.is_built_in ? '<div class="text-end"><span class="chip">Built in</span></div>' : App.menu([{ action: 'edit', label: 'Rename', icon: 'pen' }, { action: 'remove', label: 'Delete', icon: 'trash-can', danger: true }]) }],
    });
    $('#addPermission').on('click', () => App.openForm('#permissionModal', { title: 'Add permission', action: base }));
    App.actions('#permissionsTable', {
        edit: (row) => App.openForm('#permissionModal', { title: 'Rename permission', action: `${base}/${App.routeId(row)}`, method: 'PUT', values: row }),
        remove: (row) => App.remove(`${base}/${App.routeId(row)}`, { title: 'Delete this permission?', table: '#permissionsTable' }),
    });
})(jQuery);
