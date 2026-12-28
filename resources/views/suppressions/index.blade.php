@extends('layouts.app')
@section('title', 'Inactive contacts')
@section('content')
<x-page-header title="Inactive contacts" text="These numbers are inactive and will not receive campaigns in this company.">
    @can('create')<button type="button" class="btn btn-primary" id="addSuppression"><i class="fa-solid fa-plus"></i>Mark inactive</button>@endcan
</x-page-header>
<section class="panel" id="suppressions" data-delete="{{ (int) auth()->user()->can('delete') }}"><table class="table" id="suppressionsTable"><thead><tr><th>Phone</th><th>Reason</th><th>Source</th><th>Added by</th><th>Added</th><th></th></tr></thead></table></section>
<x-modal id="suppressionModal" title="Mark contact inactive" :action="route('suppressions.store')" table="#suppressionsTable" submit="Mark inactive">
    <div class="field-grid"><x-field label="Phone" for="suppressionPhone" required class="full"><input class="form-control" id="suppressionPhone" name="phone" inputmode="tel"></x-field><x-field label="Reason" for="suppressionReason" class="full"><input class="form-control" id="suppressionReason" name="reason"></x-field></div>
</x-modal>
@endsection
@push('scripts')
<script>
    App.table('#suppressionsTable', {
        url: '/suppressions', search: 'Search inactive contacts', empty: 'No inactive contact found.',
        columns: [{ data: 'phone', className: 'num' }, { data: 'reason' }, { data: 'source', sort: true, render: (source) => App.esc(App.label(source)) }, { data: 'creator' }, { data: 'created', sort: true },
            { render: () => App.menu([$('#suppressions').data('delete') && { action: 'remove', label: 'Reactivate', icon: 'rotate-left' }]) }],
    });
    $('#addSuppression').on('click', () => App.openForm('#suppressionModal', { action: '/suppressions' }));
    App.actions('#suppressionsTable', { remove: (row) => App.remove(`/suppressions/${App.routeId(row)}`, { title: 'Reactivate this contact?', text: 'Marketing messages still require recorded consent.', confirm: 'Reactivate', table: '#suppressionsTable' }) });
</script>
@endpush
