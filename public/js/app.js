(function ($) {
    'use strict';

    const body = document.body;
    const GOOD = ['completed', 'delivered', 'read', 'ready', 'active', 'success', 'opted_in', 'ok', 'processed'];
    const INFO = ['processing', 'queued', 'sent', 'accepted', 'validated', 'scheduled', 'booting', 'loading_screen', 'authenticated', 'received'];
    const WARN = ['paused', 'uncertain', 'qr', 'warning', 'duplicate'];
    const BAD = ['failed', 'rejected', 'auth_failure', 'disconnected', 'down', 'opted_out', 'unsubscribed', 'invalid', 'critical'];
    const LABELS = { qr: 'Waiting for scan', ready: 'Connected', ok: 'Healthy', uncertain: 'Checking outcome', accepted: 'Accepted by API', unknown: 'Not confirmed', opted_in: 'Opted in', opted_out: 'Opted out' };

    $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content, Accept: 'application/json' } });

    /** PHP can prepend a runtime warning to JSON. Recover the JSON without exposing HTML to users. */
    function responsePayload(xhr) {
        if (xhr.responseJSON) return xhr.responseJSON;
        const raw = String(xhr.responseText || '');
        const start = raw.indexOf('{');
        if (start < 0) return null;
        try { return JSON.parse(raw.slice(start)); } catch (_) { return null; }
    }

    const App = window.App = {
        esc: (value) => $('<div>').text(value ?? '').html().replace(/"/g, '&quot;').replace(/'/g, '&#39;'),
        url: (path) => body.dataset.baseUrl + path,
        number: (value) => Number(value ?? 0).toLocaleString(),
        routeId: (value) => value && typeof value === 'object' ? (value.route_id ?? value.id) : value,
        label: (value) => LABELS[value] ?? String(value ?? '').replace(/_/g, ' ').replace(/^./, (letter) => letter.toUpperCase()),

        badge(value, label) {
            const tone = ['sent', 'delivered', 'read'].includes(value) ? value : GOOD.includes(value) ? 'good' : BAD.includes(value) ? 'bad' : WARN.includes(value) ? 'warn' : INFO.includes(value) ? 'info' : '';
            return `<span class="status ${tone}">${App.esc(label ?? App.label(value))}</span>`;
        },

        toast: (message, icon = 'success') => Swal.fire({ toast: true, position: 'top-end', icon, title: message, timer: 3500, timerProgressBar: true, showConfirmButton: false }),

        /** Shows a failed request. Expired sessions go back to the sign-in page. */
        fail(xhr, title = 'That did not work') {
            if (xhr.statusText === 'abort') return;
            if ([401, 419].includes(xhr.status)) {
                window.location.assign(App.url('/login'));
                return;
            }
            const payload = responsePayload(xhr);
            const errors = payload?.errors;
            const text = errors ? Object.values(errors).flat().join(' ') : xhr.status === 0 ? 'The server could not be reached. Check your connection.' : payload?.message || 'The server could not complete the request. Please try again.';
            Swal.fire({ icon: 'error', title, text, confirmButtonColor: '#12694d' });
        },

        /** JSON request that resolves with the response; failures are shown unless `quiet` is set. */
        request(method, path, data, { quiet = false } = {}) {
            const isGet = method === 'GET';
            const request = $.ajax({ url: path.startsWith('http') ? path : App.url(path), method, dataType: 'json', data: isGet ? data : JSON.stringify(data ?? {}), contentType: isGet ? undefined : 'application/json' });
            return quiet ? request : request.fail((xhr) => App.fail(xhr));
        },

        async confirm({ title, text, html, confirm = 'Continue', danger = false, icon = 'warning' }) {
            const result = await Swal.fire({ title, text, html, icon, showCancelButton: true, confirmButtonText: confirm, confirmButtonColor: danger ? '#b42323' : '#12694d', reverseButtons: true, focusCancel: danger });
            return result.isConfirmed;
        },

        /** Server-side DataTable. Columns escape their value unless they bring their own `render`. */
        table(selector, { url, columns, filters, order = [], empty = 'Nothing here yet.', search = 'Search', refreshInterval = 0, ...options }) {
            const $filters = $(filters);
            const table = new DataTable(selector, {
                serverSide: true, processing: true, autoWidth: false, order, searchDelay: 350,
                pageLength: Number(body.dataset.pageLength) || 25,
                ajax: {
                    url: App.url(url),
                    data: (request) => { $filters.find('[name]').each((_, input) => { request[input.name] = input.value; }); },
                },
                columns: columns.map(({ sort = false, render, ...column }) => ({ data: null, orderable: sort, defaultContent: '', ...column, render: (value, type, row) => render ? render(value, row) : App.esc(value ?? '–') })),
                layout: { topStart: [search ? { search: { placeholder: search, text: '_INPUT_' } } : null, 'pageLength'].filter(Boolean), topEnd: $filters.length ? () => $filters[0] : null, bottomStart: 'info', bottomEnd: { paging: { numbers: 5 } } },
                language: { emptyTable: empty, zeroRecords: empty, loadingRecords: '', info: '_START_–_END_ of _TOTAL_', infoEmpty: 'No entries', infoFiltered: '(filtered from _MAX_)', lengthMenu: '_MENU_ rows', processing: 'Loading…' },
                initComplete() {
                    const $container = $(this.api().table().container());
                    $container.find('table').first().wrap('<div class="table-scroll"></div>');
                },
                ...options,
            });
            const $container = $(table.table().container());
            $container.children('.row').each((index, row) => $(row).removeClass('row mt-2 justify-content-between').addClass(row.querySelector('table') ? '' : index === 0 ? 'dt-top' : 'dt-bottom').children().removeClass((_, names) => (names.match(/(^|\s)(col|me|ms|d|justify|align)-\S+/g) || []).join(' ')));
            $container.find('.dt-top').toggle(Boolean(search) || $filters.length > 0);
            table.on('error.dt', () => {});
            table.on('xhr.dt', (event, settings, json, xhr) => { if (! json && xhr) App.fail(xhr, 'The list could not be loaded'); });
            $filters.on('change', () => table.ajax.reload());
            $(selector).data('dt', table);
            if (refreshInterval > 0) {
                const refresh = () => { if (! document.hidden && document.body.contains(table.table().node())) table.ajax.reload(null, false); };
                const timer = window.setInterval(refresh, refreshInterval * 1000);
                const namespace = `.dt-${String(selector).replace(/\W/g, '')}`;
                table.on('destroy.dt', () => { window.clearInterval(timer); $(window).off(`focus${namespace}`, refresh); });
                $(window).on(`focus${namespace}`, refresh);
            }
            return table;
        },

        reload: (selector) => $(selector).data('dt')?.ajax.reload(null, false),

        reloadAll() {
            $.fn.dataTable.tables().forEach((node) => $(node).data('dt')?.ajax.reload(null, false));
        },

        /** Row menu. Items: { action | href, label, icon, danger }. Falsy items are skipped. */
        menu(items) {
            const links = items.filter(Boolean).map((item) => item.href
                ? `<a class="dropdown-item" href="${App.esc(item.href)}"><i class="fa-solid fa-${item.icon}"></i>${App.esc(item.label)}</a>`
                : `<button type="button" class="dropdown-item ${item.danger ? 'danger' : ''}" data-action="${item.action}"><i class="fa-solid fa-${item.icon}"></i>${App.esc(item.label)}</button>`);
            return links.length ? `<div class="dropdown text-end"><button type="button" class="icon-btn sm" data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-label="Actions"><i class="fa-solid fa-ellipsis"></i></button><div class="dropdown-menu dropdown-menu-end">${links.join('')}</div></div>` : '';
        },

        /** Connects menu actions of a table to handlers that receive the row data. */
        actions(selector, handlers) {
            $(selector).on('click', '[data-action]', function () {
                handlers[this.dataset.action]?.($(selector).data('dt').row($(this).closest('tr')).data());
            });
        },

        /** Resets a modal form, points it at `action` and fills in `values`. */
        openForm(selector, { title, action, method = 'POST', values = {} }) {
            const modal = document.querySelector(selector);
            const form = modal.querySelector('form');
            form.reset();
            clearErrors($(form));
            form.action = action.startsWith('http') ? action : App.url(action);
            form.querySelector('[name="_method"]').value = method;
            if (title) modal.querySelector('.modal-title').textContent = title;
            Object.entries(values).forEach(([name, value]) => {
                const list = Array.isArray(value);
                form.querySelectorAll(`[name="${name}${list ? '[]' : ''}"]`).forEach((input) => {
                    if (input.type === 'checkbox') input.checked = list ? value.includes(input.value) : Boolean(value);
                    else input.value = typeof value === 'boolean' ? Number(value) : value ?? '';
                });
            });
            $(form).trigger('form:opened', [values]);
            bootstrap.Modal.getOrCreateInstance(modal).show();
        },

        async remove(path, { title, text, confirm = 'Delete', table }) {
            if (! await App.confirm({ title, text, confirm, danger: true })) return;
            App.request('DELETE', path).done((response) => { App.toast(response.message); App.reload(table); });
        },

        /** Repeats `task` while the tab is visible. The task returns the delay in seconds, or null to stop. */
        poll(task) {
            let timer;
            const run = async () => {
                clearTimeout(timer);
                const seconds = document.hidden ? 5 : await task().catch(() => 15);
                if (seconds) timer = setTimeout(run, seconds * 1000);
            };
            run();
            return { stop: () => clearTimeout(timer), now: run };
        },
    };

    function clearErrors($form) {
        $form.find('.is-invalid').removeClass('is-invalid');
        $form.find('.ajax-field-error').remove();
    }

    /** Puts each message under its field. Returns the messages that belong to no visible field. */
    function showErrors($form, errors) {
        const unplaced = [];
        Object.entries(errors || {}).forEach(([field, messages]) => {
            const [base, ...rest] = field.split('.');
            const nested = base + rest.map((part) => `[${part}]`).join('');
            const $input = $form.find('[name]').filter((_, input) => [field, nested, base, `${base}[]`].includes(input.name) && input.type !== 'hidden').first();
            const $anchor = $form.find(`[data-error-for="${base}"]`).first();
            const $target = $anchor.length ? $anchor : $input.closest('.input-group, .check-grid').length ? $input.closest('.input-group, .check-grid') : $input;
            if (! $target.length) {
                unplaced.push(messages[0]);
                return;
            }
            $input.addClass('is-invalid');
            $('<div class="invalid-feedback ajax-field-error d-block"></div>').text(messages[0]).insertAfter($target);
        });
        return unplaced;
    }

    const forms = 'form[data-ajax], form.auth-form, form.panel-form';
    $(forms).attr('novalidate', 'novalidate');

    /** Every password field gets the same accessible show/hide control. */
    $('input[type="password"]').each(function () {
        if ($(this).parent().hasClass('password-control')) return;
        const $input = $(this).wrap('<div class="password-control"></div>');
        $('<button type="button" class="password-toggle" aria-label="Show password" title="Show password"><i class="fa-regular fa-eye"></i></button>').insertAfter($input);
    });
    $(document).on('click', '.password-toggle', function () {
        const input = this.parentElement.querySelector('input');
        const visible = input.type === 'text';
        input.type = visible ? 'password' : 'text';
        this.setAttribute('aria-label', visible ? 'Show password' : 'Hide password');
        this.title = visible ? 'Show password' : 'Hide password';
        this.innerHTML = `<i class="fa-regular fa-eye${visible ? '' : '-slash'}"></i>`;
        input.focus();
    });

    $(document).on('submit', forms, function (event) {
        event.preventDefault();
        const form = this;
        const $form = $(form);
        const $button = $form.find('[type="submit"]').add(form.id ? `[type="submit"][form="${form.id}"]` : null).first();
        const original = $button.html();
        clearErrors($form);
        $button.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-2"></span>Please wait');

        $.ajax({ url: form.getAttribute('action'), method: 'POST', data: new FormData(form), processData: false, contentType: false, dataType: 'json' }).done((response) => {
            $form.trigger('ajax:success', [response]);
            if (response.redirect) {
                window.location.assign(response.redirect);
                return;
            }
            bootstrapModal(form)?.hide();
            form.dataset.table ? App.reload(form.dataset.table) : App.reloadAll();
            if (form.hasAttribute('data-reset-on-success')) form.reset();
            App.toast(response.message || 'Saved.');
        }).fail((xhr) => {
            const payload = responsePayload(xhr);
            if (xhr.status === 422 && payload?.errors) {
                const unplaced = showErrors($form, payload.errors);
                if (unplaced.length) Swal.fire({ icon: 'error', title: 'Please check the form', text: unplaced.join(' '), confirmButtonColor: '#12694d' });
                $form.find('.is-invalid').first().trigger('focus');
            } else {
                App.fail(xhr);
            }
            $form.trigger('ajax:error', [xhr]);
        }).always(() => $button.prop('disabled', false).html(original));
    });

    function bootstrapModal(form) {
        const modal = form.closest('.modal');
        return modal && window.bootstrap ? bootstrap.Modal.getInstance(modal) : null;
    }

    /* Sidebar */
    $('#sidebarToggle').on('click', () => {
        if (window.matchMedia('(max-width: 991.98px)').matches) {
            document.documentElement.classList.toggle('sidebar-open');
            return;
        }
        const collapsed = document.documentElement.classList.toggle('sidebar-collapsed');
        localStorage.setItem('sidebar', collapsed ? 'collapsed' : 'open');
    });
    $('.sidebar-backdrop').on('click', () => document.documentElement.classList.remove('sidebar-open'));

    /* Notification dropdown */
    const $count = $('#notificationCount');
    const showCount = (unread) => $count.text(unread > 99 ? '99+' : unread).prop('hidden', ! unread);
    $('#notificationToggle').on('show.bs.dropdown', () => {
        const $list = $('#notificationList').html('<div class="empty">Loading…</div>');
        App.request('GET', '/notifications/recent', null, { quiet: true }).done(({ data }) => {
            showCount(data.unread);
            $list.html(data.items.map((item) => `<a class="notify-item" href="${App.esc(item.url || App.url('/notifications'))}" data-notification="${item.is_read ? '' : item.id}"><span class="dot ${item.is_read ? '' : App.esc(item.severity)}"></span><div class="grow"><div>${App.esc(item.title)}</div><p>${App.esc(item.body)}</p><p>${App.esc(item.ago)}</p></div></a>`).join('') || '<div class="empty"><i class="fa-regular fa-bell"></i>No notifications yet.</div>');
        }).fail(() => $list.html('<div class="empty">Notifications could not be loaded.</div>'));
    });
    $(document).on('click', '[data-notification]', function (event) {
        if (! this.dataset.notification) return;
        event.preventDefault();
        App.request('POST', '/notifications/read', { id: this.dataset.notification }, { quiet: true }).always(() => window.location.assign(this.href));
    });
    $(document).on('click', '[data-read-all]', () => App.request('POST', '/notifications/read').done((response) => { showCount(0); App.toast(response.message); App.reload('#notificationsTable'); $('#notificationList .dot').attr('class', 'dot'); }));
    if ($count.length) {
        setInterval(() => { if (! document.hidden) App.request('GET', '/notifications/recent', null, { quiet: true }).done(({ data }) => showCount(data.unread)); }, 60000);
    }
})(jQuery);
