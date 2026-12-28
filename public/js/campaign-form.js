(function ($) {
    'use strict';

    const $form = $('#campaignForm');
    const CONTACT_FIELDS = ['name', 'phone', 'email', 'city', 'company', 'category'];
    const values = $('#variablesBox').data('values') || {};
    const mark = (text) => App.esc(text).replace(/\{\{.*?\}\}/g, (placeholder) => `<mark>${placeholder}</mark>`);
    let request;
    let previewTimer;

    function audienceMode() {
        const selected = $('[name="audience_mode"]:checked').val() === 'selected';
        $('#contact_ids').parent().prop('hidden', !selected);
        $('#contact_ids option').each((_, option) => { option.hidden = option.dataset.pool !== $('#contact_pool_id').val(); });
    }
    $('[name="audience_mode"], #contact_pool_id').on('change', function () { audienceMode(); schedulePreview(); });
    audienceMode();

    $('#message_template_id').on('change', function () {
        $('#variableFields input').each((_, input) => { values[input.dataset.name] = input.value; });
        const text = this.selectedOptions[0]?.dataset.body || '';
        $('#templateText').prop('hidden', ! text).html(mark(text));
        const names = [...new Set([...text.matchAll(/\{\{\s*([a-zA-Z_]\w*)\s*\}\}/g)].map((match) => match[1]))].filter((name) => ! CONTACT_FIELDS.includes(name));
        $('#variablesBox').prop('hidden', ! names.length);
        $('#variableFields').html(names.map((name) => `<div><label class="form-label">${App.esc(name)}</label><input class="form-control" name="variables[${App.esc(name)}]" data-name="${App.esc(name)}" maxlength="500"></div>`).join('')).find('input').each((_, input) => { input.value = values[input.dataset.name] ?? ''; });
        schedulePreview();
    }).trigger('change');

    function schedulePreview() {
        clearTimeout(previewTimer);
        previewTimer = setTimeout(preview, 350);
    }

    function preview() {
        if (! $('#contact_pool_id').val() || ! $('#message_template_id').val()) {
            $('#campaignCheck').html('<div class="empty"><i class="fa-regular fa-circle-check"></i>Select a contact list and template to check the campaign.</div>');
            return;
        }

        request?.abort();
        $('#campaignCheck').html('<div class="empty"><span class="spinner-border spinner-border-sm me-2"></span>Checking campaign…</div>');
        const data = new FormData($form[0]);
        data.delete('_method');
        request = $.ajax({ url: App.url('/campaigns/preview'), method: 'POST', data, processData: false, contentType: false, dataType: 'json' }).done(({ data: result }) => {
            const { audience, errors, messages } = result;
            const problems = errors.length
                ? `<div class="note warn mb-3"><i class="fa-solid fa-triangle-exclamation"></i><div><strong>Needs attention</strong><ul>${errors.map((error) => `<li>${App.esc(error)}</li>`).join('')}</ul></div></div>`
                : '<div class="note good mb-3"><i class="fa-solid fa-circle-check"></i><div><strong>Ready to save</strong><div>This setup can be validated and started after saving.</div></div></div>';
            $('#campaignCheck').html(problems + App.summaryTable(App.audienceRows(audience)));
            $('#messagePreview').html(messages.length
                ? messages.slice(0, 2).map((message) => `<div class="mb-3"><div class="small-text muted mb-1">${App.esc(message.name || 'Contact')}</div><div class="bubble">${mark(message.text)}</div>${message.missing.length ? `<div class="small-text text-danger mt-1">Missing: ${App.esc(message.missing.join(', '))}</div>` : ''}</div>`).join('')
                : '<div class="empty">No contact is available for a message preview.</div>');
        }).fail((xhr) => {
            if (xhr.statusText === 'abort') return;
            const message = Object.values(xhr.responseJSON?.errors || { error: [xhr.responseJSON?.message || 'The campaign could not be checked.'] }).flat().join(' ');
            $('#campaignCheck').html($('<div class="note bad"></div>').append($('<div>').text(message)));
        });
    }

    $('#contact_pool_id, #contact_ids, [name="audience_mode"], #whatsapp_instance_id, #scheduled_at').on('change', schedulePreview);
    $('#variablesBox').on('input', 'input', schedulePreview);
    $('#refreshPreview').on('click', preview);
})(jQuery);
