(function ($) {
    'use strict';

    /* Connectors */
    if (document.getElementById('connectorsTable')) {
        App.table('#connectorsTable', {
            url: '/connectors', search: null, empty: 'No connector yet. Add one with your WaAPI key to begin.',
            columns: [
                { data: 'name', sort: true, render: (name, row) => `<strong>${App.esc(name)}</strong><span class="sub">${App.esc(row.provider)}</span>` },
                { data: 'source' },
                { data: 'instances_count' },
                { data: 'last_tested', sort: true, className: 'wrap', render: (tested, row) => tested ? `${App.badge(row.test_status === 'success' ? 'success' : 'failed', row.test_status === 'success' ? 'Passed' : App.label(row.test_status))}<span class="sub">${App.esc(row.test_message)}</span><span class="sub">${App.esc(tested)}</span>` : 'Not tested' },
                { data: 'is_active', render: (active) => App.badge(active ? 'active' : 'inactive') },
                { render: () => App.menu([{ action: 'test', label: 'Test connection', icon: 'plug-circle-check' }, { action: 'edit', label: 'Edit', icon: 'pen' }, { action: 'remove', label: 'Delete', icon: 'trash-can', danger: true }]) },
            ],
        });
    }
    $('#addConnector').on('click', () => App.openForm('#connectorModal', { title: 'Add connector', action: '/connectors' }));
    $('#credentialSource').on('change', function () { $('.database-only').prop('hidden', this.value !== 'database'); });
    $('#connectorModal form').on('form:opened', (event, values) => {
        $('#credentialSource').trigger('change');
        $('#keyHint').text(values.has_api_key ? 'A key is stored. Leave this empty to keep it, unless you change the base URL.' : 'Copy it from your WaAPI account. It is encrypted and never shown again.');
    });
    App.actions('#connectorsTable', {
        edit: (row) => App.request('GET', `/connectors/${App.routeId(row)}`).done(({ data }) => App.openForm('#connectorModal', { title: 'Edit connector', action: `/connectors/${App.routeId(row)}`, method: 'PUT', values: data })),
        remove: (row) => App.remove(`/connectors/${App.routeId(row)}`, { title: 'Delete this connector?', text: 'Message history is kept.', table: '#connectorsTable' }),
        test(row) {
            Swal.fire({ title: 'Testing the API key…', didOpen: () => Swal.showLoading(), allowOutsideClick: false });
            App.request('POST', `/connectors/${App.routeId(row)}/test`).done((response) => {
                const list = response.data.instances.map((item) => `<tr><td>${App.esc(item.name)}</td><td class="text-end">${App.esc(item.id)}</td></tr>`).join('');
                Swal.fire({ icon: 'success', title: 'Connection works', html: `<p>${App.esc(response.message)}</p>${list ? `<table class="summary-table"><tr><th>Instance</th><th class="text-end">ID</th></tr>${list}</table>` : ''}`, confirmButtonColor: '#12694d' });
            }).always(() => App.reload('#connectorsTable'));
        },
    });

    /* Instances */
    if (document.getElementById('instancesTable')) {
        App.table('#instancesTable', {
            url: '/instances', search: null, empty: 'No WhatsApp instance yet.',
            columns: [
                { data: 'name', sort: true, render: (name, row) => `<strong>${App.esc(name)}</strong><span class="sub">${App.esc(row.connector)} · ID ${App.esc(row.provider_instance_id)}</span>` },
                { data: 'status', sort: true, className: 'wrap', render: (status, row) => `${App.badge(status)}${row.throttled_until ? `<span class="sub">Send protection until ${App.esc(row.throttled_until)}</span>` : ''}${row.last_error ? `<span class="sub">${App.esc(row.last_error)}</span>` : ''}` },
                { data: 'phone', render: (phone, row) => phone ? `${App.esc(phone)}<span class="sub">${App.esc(row.display_name)}</span>` : '–' },
                { data: 'webhook', render: (registered) => registered ? App.badge('active', 'Registered') : App.badge('none', 'Not registered') },
                { data: 'checked', sort: true },
                { render: (_, row) => App.menu([
                    ! row.is_connected && { action: 'connect', label: 'Connect with QR code', icon: 'qrcode' },
                    { action: 'refresh', label: 'Check status', icon: 'rotate' },
                    { action: 'webhook', label: 'Register webhook', icon: 'tower-broadcast' },
                    { action: 'reboot', label: 'Restart', icon: 'power-off' },
                    row.is_connected && { action: 'disconnect', label: 'Log out of WhatsApp', icon: 'link-slash', danger: true },
                    { action: 'remove', label: 'Remove', icon: 'trash-can', danger: true },
                ]) },
            ],
        });
    }
    $('#addInstance').on('click', () => App.openForm('#instanceModal', { action: '/instances' }));
    $('#instanceMode').on('change', function () { $('#linkField').prop('hidden', this.value !== 'link'); $('#createWarning').prop('hidden', this.value === 'link'); });
    $('#instanceModal form').on('form:opened', () => $('#instanceMode').trigger('change'))
        .on('ajax:success', (event, response) => { if (! response.data.is_connected) $('#instanceModal').one('hidden.bs.modal', () => connect(response.data)); });

    const post = (row, action) => App.request('POST', `/instances/${App.routeId(row)}/${action}`).done((response) => App.toast(response.message)).always(() => App.reload('#instancesTable'));
    App.actions('#instancesTable', {
        connect,
        refresh: (row) => App.request('GET', `/instances/${App.routeId(row)}/status`).done(({ data }) => App.toast(`${data.name}: ${App.label(data.status)}`, data.is_connected ? 'success' : 'info')).always(() => App.reload('#instancesTable')),
        webhook: (row) => post(row, 'webhook'),
        async reboot(row) { if (await App.confirm({ title: 'Restart this instance?', text: 'Sending stops while it restarts. A new QR scan may be needed.', confirm: 'Restart' })) post(row, 'reboot'); },
        async disconnect(row) { if (await App.confirm({ title: 'Log out of WhatsApp?', text: 'Running campaigns on this number are paused.', confirm: 'Log out', danger: true })) post(row, 'disconnect'); },
        async remove(row) {
            const result = await Swal.fire({ icon: 'warning', title: `Remove ${row.name}?`, text: 'Message history is kept.', input: 'checkbox', inputPlaceholder: 'Also delete it permanently at WaAPI', inputValue: 0, showCancelButton: true, confirmButtonText: 'Remove', confirmButtonColor: '#b42323', reverseButtons: true });
            if (result.isConfirmed) App.request('DELETE', `/instances/${App.routeId(row)}`, { at_provider: Boolean(result.value) }).done((response) => { App.toast(response.message); App.reload('#instancesTable'); });
        },
    });

    /* QR code: status is polled until the provider confirms the connection. */
    const STOP_AFTER = 180000;
    let current = null, poller = null, startedAt = 0, qrLoadedAt = 0;
    const frame = (html, text) => { $('#qrFrame').html(html); $('#qrText').text(text); };
    const spinner = '<span class="spinner-border text-secondary"></span>';

    function connect(row) {
        current = row;
        frame(spinner, 'Contacting WaAPI…');
        bootstrap.Modal.getOrCreateInstance('#qrModal').show();
        start();
    }
    function start() {
        poller?.stop();
        startedAt = Date.now();
        qrLoadedAt = 0;
        poller = App.poll(check);
    }
    async function check() {
        const id = App.routeId(current);
        if (! id) return null;
        if (Date.now() - startedAt > STOP_AFTER) {
            frame('<i class="fa-solid fa-hourglass-end fa-2x muted"></i>', 'The code has expired. Press Refresh for a new one.');
            return null;
        }
        const { data } = await App.request('GET', `/instances/${id}/status`, null, { quiet: true });
        if (App.routeId(current) !== id) return null;
        if (data.is_connected) {
            frame('<i class="fa-solid fa-circle-check fa-3x" style="color: var(--good)"></i>', `Connected${data.phone ? ` as ${data.phone}` : ''}.`);
            App.reload('#instancesTable');
            return null;
        }
        if (data.status === 'qr' && Date.now() - qrLoadedAt > 15000) {
            try {
                const { data: code } = await App.request('GET', `/instances/${id}/qr`, null, { quiet: true });
                if (App.routeId(current) !== id) return null;
                if (code.qr) {
                    qrLoadedAt = Date.now();
                    frame($('<img alt="WhatsApp QR code">').attr('src', code.qr), 'In WhatsApp open Linked devices, choose Link a device and scan this code.');
                }
            } catch (xhr) { frame(spinner, xhr.responseJSON?.message || 'Waiting for the QR code…'); }
        } else if (data.status !== 'qr') {
            frame(spinner, data.last_error || `Status: ${App.label(data.status)}. The code appears when the instance is ready for it.`);
        }
        return 4;
    }
    $('#qrRefresh').on('click', () => { frame(spinner, 'Loading a new code…'); start(); });
    $('#qrModal').on('hidden.bs.modal', () => { current = null; poller?.stop(); App.reload('#instancesTable'); });
})(jQuery);
