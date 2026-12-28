(function ($) {
    'use strict';

    const id = $('#campaign').data('id');
    let canRetry = false, latest = null, lastSnapshot = '', retryAt = null;

    function updateRetryCountdown() {
        const node = document.querySelector('[data-retry-countdown]');
        if (! node || ! retryAt) return;
        const remaining = Math.max(0, Math.ceil((retryAt - Date.now()) / 1000));
        const hours = Math.floor(remaining / 3600);
        const minutes = Math.floor((remaining % 3600) / 60);
        const seconds = remaining % 60;
        node.textContent = remaining ? [hours, minutes, seconds].map((value) => String(value).padStart(2, '0')).join(':') : 'Due now';
    }
    window.setInterval(updateRetryCountdown, 1000);

    const columns = App.messageColumns(() => canRetry);
    const responseColumn = columns.find(column => column.data === 'provider_message_id');
    const renderResponse = responseColumn.render;
    responseColumn.render = (value, row) => {
        const response = renderResponse(value, row);
        if (row.can_check) return response + '<button type="button" class="btn btn-default btn-sm mt-1" data-action="recheck">Check WaAPI</button>';
        if (row.missing_provider_id) {
            return response + '<span class="sub">No WaAPI message ID to check.</span>';
        }
        return response;
    };
    App.table('#messagesTable', {
        url: `/campaigns/${id}/messages`, filters: '#messageFilters', search: 'Search name or message ID', empty: 'Messages appear here after the campaign starts.',
        columns,
    });
    function filterMessages(status) {
        $('[data-delivery]').each((_, button) => button.setAttribute('aria-pressed', String(button.dataset.delivery === status)));
        $('#messageFilters [name="status"]').val(status).trigger('change');
    }
    $('[data-delivery]').on('click', function () {
        filterMessages(this.dataset.delivery);
    });
    $('.message-status-tab').on('click', function () {
        $('.message-status-tab').removeClass('active').attr('aria-pressed', 'false');
        $(this).addClass('active').attr('aria-pressed', 'true');
        $('.delivery-filters').prop('hidden', this.dataset.messageStatus !== 'sent_plus');
        filterMessages(this.dataset.messageStatus);
    });
    $('[data-bs-target="#excludedTab"]').one('shown.bs.tab', () => App.table('#excludedTable', { url: `/campaigns/${id}/excluded`, search: 'Search name', empty: 'No contact was excluded.', columns: [{ data: 'name', sort: true }, { data: 'phone', className: 'num' }, { data: 'reason', sort: true }, { data: 'detail' }] }));
    $('[data-bs-target="#overviewTab"]').on('shown.bs.tab', drawChart);
    App.actions('#messagesTable', {
        view: App.showMessage,
        recheck(row) {
            const button = $('#messagesTable [data-action="recheck"]').prop('disabled', true);
            App.request('POST', `/campaigns/${id}/messages/${App.routeId(row)}/recheck`).done(response => {
                Swal.fire({ title: 'WaAPI status check', text: response.message, icon: 'info' });
                App.reload('#messagesTable');
                poller.now();
            }).always(() => button.prop('disabled', false));
        },
        async retry(row) {
            if (await App.confirm({ icon: 'question', title: 'Send this message again?', text: 'The provider confirmed that it was not sent.', confirm: 'Retry' })) App.request('POST', `/campaigns/${id}/retry`, { message_id: App.routeId(row) }).done((response) => { App.toast(response.message); poller.now(); });
        },
    });

    function drawChart() {
        if (latest && document.getElementById('overviewTab').classList.contains('active')) App.barChart('funnelChart', ['Accepted by API', 'Sent', 'Delivered', 'Read'], ['accepted', 'sent', 'delivered', 'read'].map((key) => latest.funnel[key]), 'Messages');
    }

    const poller = App.poll(async () => {
        const { data } = await App.request('GET', `/campaigns/${id}/live`, null, { quiet: true });
        latest = data;
        canRetry = data.actions.retry;
        $('#statusBadge').html(App.badge(data.status));
        $('#progressPercent').text(`${data.progress.percent}%`);
        $('#progressBar').css('width', `${data.progress.percent}%`).parent().attr('aria-valuenow', data.progress.percent);
        $('#progressNote').text(data.is_preparing ? 'Preparing recipients…' : data.progress.eta ? `About ${data.progress.eta} left at the current pace` : data.progress.remaining ? `${App.number(data.progress.remaining)} messages remaining` : '');
        $('#statusReason').prop('hidden', ! data.status_reason).find('div').text(data.status_reason || '');
        $('[data-count]').each((_, node) => { node.textContent = App.number(node.dataset.count === 'remaining' ? data.progress.remaining : data.counts[node.dataset.count]); });
        $('[data-funnel]').each((_, node) => { node.textContent = App.number(data.funnel[node.dataset.funnel]); });
        $('[data-show]').each((_, node) => { node.hidden = ! data.actions[node.dataset.show] || (node.dataset.show === 'retry' && ! data.counts.failed); });
        $('#startedAt').text(data.started || 'Not started');
        $('#lastActivity').text(data.last_activity || '–');
        $('#completedAt').text(data.completed || '–');
        $('[data-status-count]').each((_, node) => { node.textContent = App.number(data.groups[node.dataset.statusCount]); });
        $('#nextRetryStat').prop('hidden', ! data.next_retry);
        retryAt = data.next_retry_iso ? Date.parse(data.next_retry_iso) : null;
        $('#nextRetryAt').html(data.next_retry ? `<span class="retry-date">${App.esc(data.next_retry)}</span><small class="retry-countdown"><i class="fa-solid fa-rotate"></i> Retry in <strong data-retry-countdown>00:00:00</strong></small>` : '–');
        updateRetryCountdown();
        drawChart();

        // Reload the list only when something changed, and never under an open row menu.
        const snapshot = JSON.stringify([data.counts, data.next_retry_iso]);
        if (snapshot !== lastSnapshot && ! $('#messagesTable .dropdown-menu.show').length) {
            if (lastSnapshot) App.reload('#messagesTable');
            lastSnapshot = snapshot;
        }
        return data.poll_seconds;
    });

    $('[data-run]').on('click', function () { App.campaignAction(this.dataset.run, id, () => poller.now()); });
})(jQuery);
