(function ($) {
    'use strict';

    const base = '/administration/companies';
    const count = (data, sort = false) => ({ data, sort, className: 'text-end num', render: App.number });
    App.table('#companiesTable', {
        url: base, search: 'Search companies', empty: 'No company found.',
        columns: [
            { data: 'name', sort: true },
            { data: 'slug', render: (slug) => `<code>${App.esc(slug)}</code>` },
            count('users_count', true), count('campaigns_count', true), count('pools_count'),
            { data: 'is_active', sort: true, render: (active) => App.badge(active ? 'active' : 'inactive') },
            { render: (_, row) => App.menu([{ action: 'edit', label: 'Edit', icon: 'pen' }]) },
        ],
    });
    const adminEmail = (name) => `admin@${String(name).toLowerCase().replace(/[^a-z0-9]+/g, '').replace(/^admin/, '') || 'company'}.com`;
    $('#addCompany').on('click', () => App.openForm('#companyModal', { title: 'Add company', action: base, values: { is_active: true } }));
    $('#companyName').on('input', function () {
        if (! $('#companyAdminName').data('changed')) $('#companyAdminName').val(`${this.value.trim()} Administrator`);
        if (! $('#companyAdminEmail').data('changed')) $('#companyAdminEmail').val(adminEmail(this.value));
    });
    $('#companyAdminName, #companyAdminEmail').on('input', function () { $(this).data('changed', true); });
    let step = 0;
    const showStep = (next) => {
        const last = $('[data-company-step]').length - 1;
        step = Math.max(0, Math.min(last, next));
        $('[data-company-step]').prop('hidden', true).filter(`[data-company-step="${step}"]`).prop('hidden', false);
        $('[data-company-go]').removeClass('active complete').each(function () { $(this).toggleClass('active', Number(this.dataset.companyGo) === step).toggleClass('complete', Number(this.dataset.companyGo) < step); });
        $('#companyWizardBack').prop('hidden', step === 0);
        $('#companyWizardNext').prop('hidden', step === last);
        $('#companyModal [type="submit"]').prop('hidden', step !== last);
    };
    const validStep = () => {
        const fields = $(`[data-company-step="${step}"]`).find(':input:enabled[required]').toArray();
        const invalid = fields.find((input) => ! input.checkValidity());
        if (invalid) { invalid.reportValidity(); invalid.focus(); return false; }
        if (step === 1 && $('#companyAdminPassword').val() !== $('#companyAdminPasswordConfirmation').val()) { $('#companyAdminPasswordConfirmation')[0].setCustomValidity('Passwords do not match.'); $('#companyAdminPasswordConfirmation')[0].reportValidity(); return false; }
        $('#companyAdminPasswordConfirmation')[0]?.setCustomValidity('');
        return true;
    };
    $('#companyWizardNext').on('click', () => { if (validStep()) showStep(step + 1); });
    $('#companyWizardBack').on('click', () => showStep(step - 1));
    $('[data-company-go]').on('click', function () { const target = Number(this.dataset.companyGo); if (target < step || validStep()) showStep(target); });
    $('#companyConnectorEnabled').on('change', function () {
        const editing = Boolean($('#companyModal form [name="_method"]').val() === 'PUT');
        $('#companyConnectorFields').prop('hidden', ! this.checked).find('input').each((_, input) => { input.required = this.checked && input.id !== 'companyConnectorSecret' && ! (editing && input.id === 'companyConnectorKey'); });
        $('[data-connector-off]').prop('disabled', this.checked);
    });
    $('#toggleCompanyAlerts').on('click', function () {
        const $alerts = $('.company-alert-grid input');
        const select = $alerts.filter(':checked').length !== $alerts.length;
        $alerts.prop('checked', select);
        $(this).text(select ? 'Clear all' : 'Select all');
    });
    $('.company-alert-grid').on('change', 'input', function () {
        const $alerts = $('.company-alert-grid input');
        $('#toggleCompanyAlerts').text($alerts.filter(':checked').length ? 'Clear all' : 'Select all');
    });
    $('#companyModal form').on('form:opened', (event, values) => {
        const editing = Boolean(values.id);
        $('[data-company-step]').find(':input').prop('disabled', false);
        $('#companyAdminPassword, #companyAdminPasswordConfirmation').prop('required', ! editing);
        $('.edit-only').toggle(editing);
        $('#companyModal [type="submit"]').text(editing ? 'Save company' : 'Create company');
        $('#companyAdminName, #companyAdminEmail').removeData('changed');
        if (! editing) $('#companyConnectorEnabled').prop('checked', false);
        $('#companyConnectorEnabled').trigger('change');
        $('.company-alert-grid input').first().trigger('change');
        showStep(0);
    });
    App.actions('#companiesTable', {
        edit: (row) => App.openForm('#companyModal', { title: `Edit ${row.name}`, action: `${base}/${App.routeId(row)}`, method: 'PUT', values: row }),
    });
})(jQuery);
