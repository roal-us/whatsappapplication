(function ($) {
    'use strict';

    const $filters = $('#reportFilters');
    const query = () => $filters.serializeArray().filter((field) => field.value !== '');
    const rate = (value) => `${value}%`;
    const COLUMNS = [['total', 'Messages'], ['accepted', 'Accepted'], ['sent', 'Sent'], ['delivered', 'Delivered'], ['read', 'Read'], ['failed', 'Failed'], ['delivery_rate', 'Delivery rate'], ['read_rate', 'Read rate'], ['failure_rate', 'Failure rate']];
    const cell = (key, value) => key.endsWith('_rate') ? rate(value) : App.number(value);

    function load() {
        $('#reportBody').css('opacity', .5);
        App.request('GET', '/reports/data', query()).done(({ data }) => {
            $('[data-campaigns-created]').text(App.number(data.campaigns_created));
            $('[data-total]').each((_, node) => { node.textContent = cell(node.dataset.total, data.totals[node.dataset.total]); });
            const pick = (key) => data.trend.map((day) => day[key]);
            App.lineChart('trendChart', pick('day'), [{ label: 'Accepted by API', data: pick('accepted') }, { label: 'Failed', data: pick('failed') }, { label: 'Delivered', data: pick('delivered') }]);
            const statuses = Object.entries(data.statuses);
            App.barChart('statusChart', statuses.map(([status]) => App.label(status)), statuses.map(([, count]) => count), 'Messages');
            $('[data-group]').each((_, node) => {
                const rows = data[node.dataset.group];
                $(node).html(rows.length ? `<table class="table"><thead><tr><th>Name</th>${COLUMNS.map(([, label]) => `<th class="text-end">${label}</th>`).join('')}</tr></thead><tbody>${rows.map((row) => `<tr><td>${node.dataset.group === 'campaigns' ? `<a href="${App.url(`/campaigns/${App.routeId(row)}`)}">${App.esc(row.name)}</a>` : App.esc(row.name)}</td>${COLUMNS.map(([key]) => `<td class="text-end num">${cell(key, row[key])}</td>`).join('')}</tr>`).join('')}</tbody></table>` : '<div class="empty">No messages match these filters.</div>');
            });
        }).always(() => $('#reportBody').css('opacity', 1));
    }
    $filters.on('change', load).on('submit', (event) => event.preventDefault());
    $('#reportBreakdown').on('change', function () { $('[data-group]').prop('hidden', true).filter(`[data-group="${this.value}"]`).prop('hidden', false); });
    $('[data-export]').on('click', function () { window.location.assign(App.url(`/reports/export?${$.param([...query(), { name: 'group', value: this.dataset.export }, { name: 'format', value: this.dataset.format }])}`)); });
    load();
})(jQuery);
