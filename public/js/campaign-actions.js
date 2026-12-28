(function () {
    'use strict';

    const number = App.number;
    const errorList = (errors) => `<div class="note bad text-start"><ul>${errors.map((error) => `<li>${App.esc(error)}</li>`).join('')}</ul></div>`;

    App.audienceRows = (audience) => [
        ['Total contacts', number(audience.total)], ['Eligible', number(audience.eligible)], ['Excluded', number(audience.excluded)],
        ...Object.entries(audience.reasons).map(([reason, count]) => [`– ${reason}`, number(count)]),
        ['Missing variables', Object.entries(audience.missing).map(([name, count]) => `${name} (${number(count)})`).join(', ') || 'None'],
    ];
    App.summaryTable = (rows) => `<table class="summary-table">${rows.map(([label, value]) => `<tr><th>${App.esc(label)}</th><td>${App.esc(value ?? '–')}</td></tr>`).join('')}</table>`;

    async function start(id) {
        Swal.fire({ title: 'Checking the campaign…', didOpen: () => Swal.showLoading(), allowOutsideClick: false });
        const { data } = await App.request('GET', `/campaigns/${id}/summary`);
        if (data.errors.length) {
            await Swal.fire({ icon: 'error', title: 'This campaign cannot start yet', html: errorList(data.errors), confirmButtonColor: '#12694d' });
            return false;
        }
        const confirmed = await App.confirm({
            icon: 'question', title: data.scheduled ? 'Schedule this campaign?' : 'Start this campaign?', confirm: data.scheduled ? 'Schedule campaign' : 'Start campaign',
            html: App.summaryTable([
                ['Campaign', data.name], ['Connector', data.connector], ['WhatsApp instance', data.instance], ['Contact pool', data.pool], ['Template', data.template],
                ...App.audienceRows(data.audience), ['Start', data.scheduled || 'Immediately'], ['Interval', `${data.interval} seconds between messages`], ['Sending hours', data.window], ['Expected duration', data.duration ? `At least ${data.duration}` : '–'],
            ]) + '<p class="small-text muted mt-3 mb-0">Recipients, template and settings are locked once the campaign starts.</p>',
        });
        return confirmed ? App.request('POST', `/campaigns/${id}/start`, { confirmed: true }) : false;
    }

    async function validate(id) {
        Swal.fire({ title: 'Checking the campaign…', didOpen: () => Swal.showLoading(), allowOutsideClick: false });
        const response = await App.request('POST', `/campaigns/${id}/validate`);
        await Swal.fire({ icon: response.success ? 'success' : 'error', title: response.message, html: (response.data.errors.length ? errorList(response.data.errors) : '') + App.summaryTable(App.audienceRows(response.data.audience)), confirmButtonColor: '#12694d' });
        return null;
    }

    const QUESTIONS = {
        pause: { title: 'Pause this campaign?', text: 'No further messages are submitted until you resume it.', confirm: 'Pause' },
        resume: { title: 'Resume this campaign?', text: 'The remaining messages are sent.', confirm: 'Resume', icon: 'question' },
        cancel: { title: 'Cancel this campaign?', text: 'Unsent messages are cancelled for good. Messages already sent are not affected.', confirm: 'Cancel campaign', danger: true },
        retry: { title: 'Retry failed messages?', text: 'Only messages that were certainly not sent are queued again. Unregistered numbers and unclear outcomes are left out.', confirm: 'Retry', icon: 'question' },
    };

    /** Runs a campaign action after confirmation, then calls `done`. */
    App.campaignAction = async (action, id, done) => {
        try {
            let response;
            if (action === 'start') response = await start(id);
            else if (action === 'validate') response = await validate(id);
            else response = await App.confirm(QUESTIONS[action]) ? await App.request('POST', `/campaigns/${id}/${action}`) : false;
            if (response) App.toast(response.message);
            if (response !== false) done();
        } catch { /* App.request already showed the error. */ }
    };
})();
