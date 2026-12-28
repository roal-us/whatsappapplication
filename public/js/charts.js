(function () {
    'use strict';

    const SERIES = ['#257de0', '#f47230', '#00b894', '#f2a600', '#ee7fac', '#008a17', '#6a4ce2', '#ec4647'];
    const charts = {};

    Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
    Chart.defaults.font.size = 12;
    Chart.defaults.color = '#666666';
    Chart.defaults.maintainAspectRatio = false;
    Chart.defaults.animation = false;

    const scales = (horizontal) => {
        const value = { beginAtZero: true, border: { display: false }, grid: { color: '#e7e7e7' }, ticks: { precision: 0, maxTicksLimit: 6 } };
        const category = { border: { color: '#c9ced3' }, grid: { display: false }, ticks: { maxRotation: 0, autoSkipPadding: 16 } };
        return horizontal ? { x: value, y: category } : { x: category, y: value };
    };

    function draw(id, config) {
        if (charts[id]) {
            charts[id].data.labels = config.data.labels;
            charts[id].data.datasets.forEach((dataset, index) => { dataset.data = config.data.datasets[index].data; });
            charts[id].update();
            return;
        }
        charts[id] = new Chart(document.getElementById(id), config);
    }

    /** Series: [{ label, data }]. Colors follow the given order, so keep it stable. */
    App.lineChart = (id, labels, series) => draw(id, {
        type: 'line',
        data: { labels, datasets: series.map((item, index) => ({ ...item, borderColor: SERIES[index], backgroundColor: SERIES[index], borderWidth: 2, pointRadius: labels.length < 2 ? 4 : 0, pointHoverRadius: 5, tension: 0 })) },
        options: { interaction: { mode: 'index', intersect: false }, scales: scales(false), plugins: { legend: { position: 'top', align: 'start', labels: { usePointStyle: true, pointStyle: 'line', boxWidth: 22 } } } },
    });

    App.barChart = (id, labels, data, label) => draw(id, {
        type: 'bar',
        data: { labels, datasets: [{ label, data, backgroundColor: SERIES[0], borderRadius: 4, maxBarThickness: 20 }] },
        options: { indexAxis: 'y', scales: scales(true), plugins: { legend: { display: false } } },
    });
})();
