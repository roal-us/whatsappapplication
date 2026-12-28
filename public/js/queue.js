(function ($) {
    'use strict';

    const FORMAT = { average_ms: (value) => `${App.number(value)} ms`, waiting_seconds: (value) => `${App.number(value)} s`, last_success: (value) => value || 'None' };
    const emptyRow = (columns, text) => `<tr><td colspan="${columns}" class="empty">${text}</td></tr>`;
    App.table('#historyTable', { url: '/queue/history', filters: '#queueHistoryFilters', search: 'Search jobs', empty: 'No jobs have run yet.', columns: [{ data: 'job', sort: true }, { data: 'company' }, { data: 'queue', sort: true }, { data: 'status', render: (status) => App.badge(status) }, { data: 'duration', sort: true, className: 'text-end num' }, { data: 'error', className: 'wrap', render: (error) => App.esc(error || '–') }, { data: 'finished', sort: true }] });

    const poller = App.poll(async () => {
        const [{ data }, failed] = await Promise.all([App.request('GET', '/queue/status', null, { quiet: true }), App.request('GET', '/queue/failed', null, { quiet: true })]);
        $('[data-queue]').each((_, node) => { const key = node.dataset.queue; node.textContent = (FORMAT[key] || App.number)(data[key]); });
        $('#workerWarning').prop('hidden', data.workers > 0);
        $('#workers').html(data.worker_list.map((worker) => `<tr><td>${App.esc(worker.name)}</td><td>${App.esc(worker.company)}</td><td>${App.esc(worker.job || 'Idle')}</td><td>${App.esc(worker.started)}</td><td>${App.badge(worker.is_recent ? 'ok' : 'none', worker.seen)}</td></tr>`).join('') || emptyRow(5, 'No worker has reported in the last day.'));
        $('#queues').html(Object.entries(data.queues).map(([name, count]) => `<li><span class="grow">${App.esc(name)}</span><span class="num">${App.number(count)}</span></li>`).join('') || '<li class="muted">All queues are empty.</li>');
        $('#failedJobs').html(failed.data.map((job) => `<tr><td>${App.esc(job.job)}</td><td>${App.esc(job.queue)}</td><td class="wrap">${App.esc(job.error)}</td><td>${App.esc(job.failed)}</td><td class="text-end">${job.retryable ? `<button type="button" class="btn btn-sm btn-default" data-retry="${App.esc(job.uuid)}">Retry</button>` : '<span class="small-text muted" title="The outcome is checked with the provider instead, to avoid a duplicate message.">Handled by the campaign</span>'}</td></tr>`).join('') || emptyRow(5, 'No failed jobs.'));
        $('#retryAll').prop('disabled', ! failed.data.some((job) => job.retryable));
        $('#clearFailed').prop('disabled', ! failed.data.length);
        return 5;
    });
    const retry = (uuid) => App.request('POST', '/queue/failed/retry', uuid ? { uuid } : {}).done((response) => { App.toast(response.message); poller.now(); });
    $('#failedJobs').on('click', '[data-retry]', function () { retry(this.dataset.retry); });
    $('#retryAll').on('click', async () => { if (await App.confirm({ icon: 'question', title: 'Retry all failed jobs?', text: 'Message sends are left out and handled by their campaign.', confirm: 'Retry' })) retry(); });
    $('#clearFailed').on('click', async () => { if (await App.confirm({ title: 'Clear the failed jobs list?', text: 'The jobs cannot be retried afterwards.', confirm: 'Clear', danger: true })) App.request('DELETE', '/queue/failed').done((response) => { App.toast(response.message); poller.now(); }); });
})(jQuery);
