(function ($) {
    'use strict';

    const can = $('#templates').data();
    App.table('#templatesTable', {
        url: '/templates', search: 'Search templates', empty: 'No template found.',
        columns: [
            { data: 'name', sort: true, render: (name, row) => `<strong>${App.esc(name)}</strong><span class="sub">${App.esc(row.description)}</span>` },
            { data: 'excerpt', className: 'wrap', render: (excerpt, row) => `${App.esc(excerpt)}<div class="mt-1">${row.variables.map((name) => `<span class="chip">${App.esc(name)}</span>`).join(' ')}</div>` },
            { data: 'category', sort: true },
            { data: 'is_active', render: (active) => App.badge(active ? 'active' : 'inactive') },
            { data: 'created', sort: true, render: (created, row) => `${App.esc(created)}<span class="sub">${App.esc(row.creator)}</span>` },
            { render: (_, row) => App.menu([can.edit && { action: 'edit', label: 'Edit', icon: 'pen' }, can.edit && { action: 'toggle', label: row.is_active ? 'Deactivate' : 'Activate', icon: 'power-off' }, can.delete && { action: 'remove', label: 'Delete', icon: 'trash-can', danger: true }]) },
        ],
    });
    $('#addTemplate').on('click', () => App.openForm('#templateModal', { title: 'New template', action: '/templates' }));
    App.actions('#templatesTable', {
        edit: (row) => App.request('GET', `/templates/${App.routeId(row)}`).done(({ data }) => App.openForm('#templateModal', { title: 'Edit template', action: `/templates/${App.routeId(row)}`, method: 'PUT', values: data })),
        toggle: (row) => App.request('PATCH', `/templates/${App.routeId(row)}/status`).done((response) => { App.toast(response.message); App.reload('#templatesTable'); }),
        remove: (row) => App.remove(`/templates/${App.routeId(row)}`, { title: `Delete ${row.name}?`, text: 'Campaigns that already started keep their own copy.', table: '#templatesTable' }),
    });

    const $body = $('#templateBody');
    let timer, request;
    const mark = (text) => App.esc(text).replace(/\{\{.*?\}\}/g, (placeholder) => `<mark>${placeholder}</mark>`);
    function preview() {
        request?.abort();
        request = App.request('POST', '/templates/preview', { body: $body.val() }, { quiet: true }).done(({ data }) => {
            $('#templateLength').text(`${data.characters} / 4096`);
            $('#templateVariables').text(data.variables.length ? `Variables: ${data.variables.join(', ')}` : 'No variables');
            $('#templatePreview').html(mark(data.sample.text) || '<span class="muted">Your message appears here.</span>');
            const warnings = [data.malformed && 'A placeholder is not written correctly. Use {{variable_name}}.', data.sample.missing.length && `Not a standard field: ${data.sample.missing.join(', ')}. Every contact needs a custom field with this name, or set one value for the whole campaign.`].filter(Boolean);
            $('#templateWarning').prop('hidden', ! warnings.length).find('div').text(warnings.join(' '));
        });
    }
    $body.on('input', () => { clearTimeout(timer); timer = setTimeout(preview, 300); });
    $('#templateModal form').on('form:opened', (event, values) => {
        $('#templateMediaUpload').val('');
        $('#removeMedia').prop('checked', false);
        $('#removeMediaBox').prop('hidden', ! values.media_url);
        preview();
    });
    $('#templateMediaUpload').on('change', function () {
        if (this.files.length) {
            $('#templateMedia').val('');
            $('#removeMedia').prop('checked', false);
        }
    });
    $('#templateMedia').on('input', function () {
        if (this.value) {
            $('#templateMediaUpload').val('');
            $('#removeMedia').prop('checked', false);
        }
    });
    $('#removeMedia').on('change', function () {
        if (this.checked) $('#templateMedia, #templateMediaUpload').val('');
    });
    $('.insert-variable').on('click', function () {
        const field = $body[0];
        field.setRangeText(`{{${this.dataset.name}}}`, field.selectionStart, field.selectionEnd, 'end');
        field.focus();
        $body.trigger('input');
    });
})(jQuery);
