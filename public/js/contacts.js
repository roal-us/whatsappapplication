(function ($) {
    'use strict';

    const pool = $('#pool').data();
    const base = `/pools/${pool.id}`;
    const selected = new Set();

    App.table('#contactsTable', {
        url: `${base}/contacts`, filters: '#contactFilters', search: 'Search contacts', empty: 'No contacts found.',
        columns: [
            { data: 'id', render: (id) => `<input type="checkbox" class="form-check-input select-row" value="${id}" aria-label="Select" ${selected.has(id) ? 'checked' : ''}>` },
            { data: 'name', sort: true, render: (name, row) => `${App.esc(name || 'No name')}<span class="sub">${App.esc(row.email)}</span>` },
            { data: 'phone', className: 'num' },
            { data: 'city', sort: true, render: (city) => App.esc(city || '—') },
            { data: 'company', sort: true, render: (company, row) => `${App.esc(company || '—')}${row.category ? `<span class="sub">${App.esc(row.category)}</span>` : ''}` },
            { data: 'created', sort: true },
            { render: () => App.menu([pool.edit && { action: 'edit', label: 'Edit', icon: 'pen' }, pool.delete && { action: 'remove', label: 'Delete', icon: 'trash-can', danger: true }]) },
        ],
    });
    const refreshCounts = () => App.request('GET', base, null, { quiet: true }).done(({ data }) => ['submitted_count', 'contacts_count', 'invalid_count', 'duplicate_count', 'unsubscribed_count'].forEach((key, index) => $('#poolCounts dd').eq(index).text(App.number(data[key]))));
    $('#contactsTable').on('xhr.dt', refreshCounts);

    /* Selection */
    const showSelection = () => $('#deleteSelected').prop('hidden', ! selected.size).text(`Delete ${selected.size} selected`);
    $('#contactsTable').on('change', '.select-row', function () { selected[this.checked ? 'add' : 'delete'](Number(this.value)); showSelection(); })
        .on('draw.dt', () => $('#selectAll').prop('checked', false));
    $('#selectAll').on('change', function () { $('.select-row').prop('checked', this.checked).trigger('change'); });
    $('#deleteSelected').on('click', async () => {
        if (! await App.confirm({ title: `Delete ${selected.size} contacts?`, text: 'Campaign history is kept.', confirm: 'Delete', danger: true })) return;
        App.request('DELETE', `${base}/contacts-bulk`, { ids: [...selected] }).done((response) => { selected.clear(); showSelection(); App.toast(response.message); App.reload('#contactsTable'); });
    });

    /* Contact form */
    let fieldIndex = 0;
    const addField = (label = '', value = '') => {
        const index = fieldIndex++;
        $(`<div class="input-group mb-2"><input class="form-control" name="custom[${index}][label]" placeholder="Field name" aria-label="Field name"><input class="form-control" name="custom[${index}][value]" placeholder="Value" aria-label="Value"><button type="button" class="btn btn-default remove-field" aria-label="Remove"><i class="fa-solid fa-xmark"></i></button></div>`)
            .find('input').first().val(label).end().last().val(value).end().end().appendTo('#customFields');
    };
    $('#addCustomField').on('click', () => addField());
    $('#customFields').on('click', '.remove-field', function () { $(this).parent().remove(); });
    $('#contactModal form').on('form:opened', (event, values) => {
        $('#customFields').empty();
        Object.entries(values.custom_fields || {}).forEach(([key, value]) => addField(key, value));
        $('#contactPhone').prop('disabled', values.phone_editable === false);
    });
    $('#addContact').on('click', () => App.openForm('#contactModal', { title: 'Add contact', action: `${base}/contacts` }));
    App.actions('#contactsTable', {
        edit: (row) => App.request('GET', `${base}/contacts/${App.routeId(row)}`).done(({ data }) => App.openForm('#contactModal', { title: 'Edit contact', action: `${base}/contacts/${App.routeId(row)}`, method: 'PUT', values: data })),
        remove: (row) => App.remove(`${base}/contacts/${App.routeId(row)}`, { title: 'Delete this contact?', text: 'Campaign history is kept.', table: '#contactsTable' }),
    });

    /* Import history */
    const count = (data) => ({ data, className: 'text-end num', render: App.number });
    $('[data-bs-target="#importsTab"]').one('shown.bs.tab', () => App.table('#importsTable', {
        url: `${base}/imports`, search: null, empty: 'No files were imported into this pool.',
        columns: [
            { data: 'original_name', render: (name, row) => `${App.esc(name)}<span class="sub">${App.esc(row.created)}</span>` },
            { data: 'status', render: (status, row) => `${App.badge(status)}${row.error_message ? `<span class="sub">${App.esc(row.error_message)}</span>` : ''}` },
            count('total_rows'), count('imported_rows'), count('duplicate_rows'), count('invalid_rows'),
            { data: 'rejected_url', render: (url) => url ? `<a href="${App.esc(url)}">Rejected rows</a>` : '' },
        ],
    })).on('shown.bs.tab', () => App.reload('#importsTable'));

    /* Import wizard: upload, map columns, follow progress */
    const TARGETS = { skip: 'Do not import', phone: 'Phone', name: 'Name', email: 'Email', city: 'City', company: 'Company', category: 'Category', custom: 'Custom field' };
    let step = 'upload', upload = null, poller = null;
    const $next = $('#importNext');
    const show = (name) => {
        step = name;
        $('#importUpload').prop('hidden', name !== 'upload');
        $('#importMap').prop('hidden', name !== 'map');
        $('#importProgress').prop('hidden', name !== 'progress');
        $next.prop('hidden', name === 'progress').text(name === 'map' ? 'Start import' : 'Upload and preview');
    };
    const busy = (request) => { $next.prop('disabled', true); return request.always(() => $next.prop('disabled', false)); };

    $('#uploadForm').on('submit', (event) => { event.preventDefault(); $next.trigger('click'); });
    $next.on('click', () => {
        if (step === 'upload') {
            const file = $('#importFile')[0].files[0];
            const $error = $('#importFileError').prop('hidden', true).text('');
            if (! file) { $error.text('Choose a CSV or Excel file.').prop('hidden', false); return; }
            if (! /\.(csv|txt|xlsx)$/i.test(file.name)) { $error.text('Only CSV, TXT, and Excel (.xlsx) files are accepted.').prop('hidden', false); return; }
            if (file.size > 20 * 1024 * 1024) { $error.text('The file must not be larger than 20 MB.').prop('hidden', false); return; }
            busy($.ajax({ url: App.url(`${base}/imports`), method: 'POST', data: new FormData($('#uploadForm')[0]), processData: false, contentType: false, dataType: 'json' })).done(({ data }) => { upload = data; drawMapping(); show('map'); }).fail((xhr) => {
                const message = Object.values(xhr.responseJSON?.errors || {}).flat()[0] || xhr.responseJSON?.message;
                if (xhr.status === 422 && message) $error.text(message).prop('hidden', false);
                else App.fail(xhr, 'The file was not accepted');
            });
            return;
        }
        $('#mapError').text('');
        const mapping = $('#mapTable select').map((_, select) => select.value).get();
        busy(App.request('POST', upload.start_url, { mapping, country_code: $('#importCountry').val() }, { quiet: true }))
            .done(() => { show('progress'); follow(); })
            .fail((xhr) => xhr.status === 422 ? $('#mapError').text(Object.values(xhr.responseJSON.errors || { a: [xhr.responseJSON.message] }).flat().join(' ')) : App.fail(xhr));
    });

    function drawMapping() {
        $('#importInfo').text(`${App.number(upload.total)} rows found. Choose what each column contains.`);
        const options = (chosen) => Object.entries(TARGETS).map(([value, label]) => `<option value="${value}" ${value === chosen ? 'selected' : ''}>${label}</option>`).join('');
        $('#mapTable').html(`<thead><tr>${upload.headers.map((header, index) => `<th><div class="mb-1">${App.esc(header)}</div><select class="form-select form-select-sm" style="min-width: 150px" aria-label="Field for ${App.esc(header)}">${options(upload.suggested[index])}</select></th>`).join('')}</tr></thead><tbody>${upload.preview.map((row) => `<tr>${row.map((cell) => `<td>${App.esc(cell)}</td>`).join('')}</tr>`).join('')}</tbody>`);
    }
    function follow() {
        $('#importResult').empty();
        poller = App.poll(async () => {
            const { data } = await App.request('GET', upload.status_url, null, { quiet: true });
            $('#progressText').text(data.status === 'processing' ? (data.processed_rows ? `${App.number(data.processed_rows)} of ${App.number(data.total_rows)} rows processed` : 'Waiting for the queue worker…') : App.label(data.status));
            $('#progressPercent').text(`${data.percent}%`);
            $('#progressBar').css('width', `${data.percent}%`);
            if (data.status === 'processing') return 2;
            $('#importResult').html(`<dl class="kv"><dt>Imported</dt><dd>${App.number(data.imported_rows)}</dd><dt>Duplicate</dt><dd>${App.number(data.duplicate_rows)}</dd><dt>Invalid</dt><dd>${App.number(data.invalid_rows)}</dd></dl>${data.error_message ? `<div class="note bad mt-3"><div>${App.esc(data.error_message)}</div></div>` : ''}${data.rejected_url ? `<a class="btn btn-default mt-3" href="${App.esc(data.rejected_url)}"><i class="fa-solid fa-download"></i>Download rejected rows</a>` : ''}`);
            App.reload('#contactsTable');
            return null;
        });
    }
    $('#importModal').on('hidden.bs.modal', () => { poller?.stop(); $('#uploadForm')[0].reset(); show('upload'); App.reload('#importsTable'); });
})(jQuery);
