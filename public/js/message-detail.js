(function ($) {
    'use strict';

    /** Columns shared by the campaign monitor and the message logs. */
    App.messageColumns = (canRetry) => [
        { data: 'name', sort: true, render: (name, row) => `${App.esc(name || 'No name')}<span class="sub num">${App.esc(row.phone)}</span>` },
        { data: 'preview', className: 'wrap' },
        { data: 'status', sort: true, render: (status) => App.badge(status) },
        { data: 'provider_message_id', className: 'wrap', render: (messageId, row) => row.error ? `${App.esc(row.error)}<span class="sub">${App.esc(row.error_message)}</span>` : messageId ? `<code class="small-text">${App.esc(messageId)}</code>` : '–' },
        { data: 'attempts', sort: true, className: 'text-end num' },
        { data: 'last_attempt', sort: true, render: (last, row) => {
            const timing = last ? App.esc(last) : 'Not attempted yet';
            if (!row.next_attempt || !['pending', 'queued'].includes(row.status)) return timing;
            const label = last ? 'Next retry' : 'Scheduled';
            return timing + '<span class="sub">' + label + ': ' + App.esc(row.next_attempt) + '</span>';
        } },
        { render: (_, row) => App.menu([{ action: 'view', label: 'Details', icon: 'eye' }, canRetry() && row.retryable && { action: 'retry', label: 'Retry', icon: 'rotate-right' }]) },
    ];

    App.showMessage = (row) => App.request('GET', `/messages/${App.routeId(row)}`).done(({ data }) => {
        const pairs = [['Status', null], ['Campaign', data.campaign], ['Recipient', `${data.name || 'No name'}, ${data.phone}`], ['Internal ID', data.uuid], ['Provider message ID', data.provider_message_id], ['API HTTP status', data.http_status], ['Provider status', data.provider_status], ['Attempts', data.attempts], ['Error', data.error && `${data.error}: ${data.error_message}`], ...Object.entries(data.timeline)].filter(([label, value]) => label === 'Status' || (value !== null && value !== undefined && value !== ''));
        $('#messageDetail').html(`<div class="bubble mb-4">${App.esc(data.body)}</div>${data.media_url ? `<p class="small-text">Media: ${App.esc(data.media_url)}</p>` : ''}<dl class="kv">${pairs.map(([label, value]) => `<dt>${App.esc(label)}</dt><dd>${label === 'Status' ? App.badge(data.status) : App.esc(value)}</dd>`).join('')}</dl>${data.requests.length ? `<h3 class="h6 mt-4">API requests</h3><div class="table-scroll"><table class="table"><thead><tr><th>Time</th><th>HTTP</th><th>Outcome</th><th>Duration</th></tr></thead><tbody>${data.requests.map((request) => `<tr><td>${App.esc(request.at)}</td><td>${App.esc(request.http_status ?? '–')}</td><td>${App.esc(App.label(request.outcome))}<span class="sub">${App.esc(request.message)}</span></td><td>${App.esc(request.duration_ms)} ms</td></tr>`).join('')}</tbody></table></div>` : ''}`);
        bootstrap.Modal.getOrCreateInstance('#messageModal').show();
    });
})(jQuery);
