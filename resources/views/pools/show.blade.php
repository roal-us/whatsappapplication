@extends('layouts.app')
@section('title', 'Contact pool')
@section('content')
<x-page-header :title="$pool->name" :text="$pool->description">
    @can('export')
        <div class="dropdown"><button type="button" class="btn btn-default dropdown-toggle" data-bs-toggle="dropdown">Export</button><div class="dropdown-menu"><a class="dropdown-item" href="{{ route('pools.export', $pool) }}?format=csv">CSV</a><a class="dropdown-item" href="{{ route('pools.export', $pool) }}?format=xlsx">Excel</a></div></div>
    @endcan
    @can('import')<button type="button" class="btn btn-default" data-bs-toggle="modal" data-bs-target="#importModal"><i class="fa-solid fa-file-import"></i>Import</button>@endcan
    @can('create')
        <button type="button" class="btn btn-default" data-bs-toggle="modal" data-bs-target="#bulkModal">Add several</button>
        <button type="button" class="btn btn-primary" id="addContact"><i class="fa-solid fa-plus"></i>Add contact</button>
    @endcan
</x-page-header>
<div id="poolCounts"><x-stats :items="['Submitted' => $counts['submitted_count'], 'Contacts' => $counts['contacts_count'], 'Invalid' => $counts['invalid_count'], 'Duplicate' => $counts['duplicate_count'], 'Inactive' => $counts['unsubscribed_count']]" /></div>
<ul class="nav nav-tabs" role="tablist">
    <li><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#contactsTab" type="button">Contacts</button></li>
    <li><button class="nav-link" data-bs-toggle="tab" data-bs-target="#importsTab" type="button">Imports</button></li>
</ul>
<div class="tab-content" id="pool" data-id="{{ $pool->getRouteKey() }}" data-edit="{{ (int) auth()->user()->can('edit') }}" data-delete="{{ (int) auth()->user()->can('delete') }}">
    <div class="tab-pane active" id="contactsTab"><section class="panel">
        <div class="filters" id="contactFilters">@can('delete')<button type="button" class="btn btn-default text-danger" id="deleteSelected" hidden></button>@endcan</div>
        <table class="table" id="contactsTable"><thead><tr><th><input type="checkbox" class="form-check-input" id="selectAll" aria-label="Select all"></th><th>Contact</th><th>Phone</th><th>Location</th><th>Details</th><th>Added</th><th></th></tr></thead></table>
    </section></div>
    <div class="tab-pane" id="importsTab"><section class="panel"><table class="table" id="importsTable"><thead><tr><th>File</th><th>Status</th><th class="text-end">Rows</th><th class="text-end">Imported</th><th class="text-end">Duplicate</th><th class="text-end">Invalid</th><th></th></tr></thead></table></section></div>
</div>

<x-modal id="contactModal" title="Add contact" :action="route('pools.contacts.store', $pool)" table="#contactsTable" size="modal-lg" submit="Save contact">
    <div class="field-grid">
        <x-field label="Phone" for="contactPhone" required :help="'Numbers without a country code use +'.$countryCode.'.'"><input class="form-control" id="contactPhone" name="phone" inputmode="tel"></x-field>
        <x-field label="Name" for="contactName"><input class="form-control" id="contactName" name="name"></x-field>
        <x-field label="Email" for="contactEmail"><input class="form-control" id="contactEmail" name="email" type="email"></x-field>
        <x-field label="City" for="contactCity"><input class="form-control" id="contactCity" name="city"></x-field>
        <x-field label="Company" for="contactCompany"><input class="form-control" id="contactCompany" name="company"></x-field>
        <x-field label="Category" for="contactCategory"><input class="form-control" id="contactCategory" name="category"></x-field>
        <div class="full"><div class="form-label">Custom fields</div><div id="customFields"></div><button type="button" class="btn btn-sm btn-default" id="addCustomField"><i class="fa-solid fa-plus"></i>Add field</button></div>
    </div>
</x-modal>
<x-modal id="bulkModal" title="Add several contacts" :action="route('pools.contacts.bulk', $pool)" table="#contactsTable" submit="Add contacts" :reset="true">
    <x-field label="One contact per line" for="bulkLines" help="Phone number, optionally followed by a comma and a name."><textarea class="form-control" id="bulkLines" name="lines" rows="9" placeholder="0300 1234567, Ayesha Khan&#10;+92 321 7654321"></textarea></x-field>
</x-modal>
<x-modal id="importModal" title="Import contacts" size="modal-xl">
    <div id="importUpload">
        <form id="uploadForm">
            <x-field label="CSV or Excel file" for="importFile" help="The first row must contain column titles. Up to 20 MB and 200,000 rows."><input class="form-control" type="file" id="importFile" name="file" accept=".csv,.xlsx,.txt"></x-field>
            <div class="invalid-feedback d-block" id="importFileError" hidden></div>
            <div class="d-flex flex-wrap gap-2 mt-3">
                <a class="btn btn-default" href="{{ route('pools.imports.template', ['pool' => $pool, 'format' => 'csv']) }}"><i class="fa-solid fa-file-csv"></i>Download CSV template</a>
                <a class="btn btn-default" href="{{ route('pools.imports.template', ['pool' => $pool, 'format' => 'xlsx']) }}"><i class="fa-solid fa-file-excel"></i>Download Excel template</a>
            </div>
            <div class="note mt-3"><i class="fa-solid fa-circle-info"></i><div>Import phone numbers and basic contact information. Duplicate and invalid rows are skipped automatically.</div></div>
        </form>
    </div>
    <div id="importMap" hidden>
        <p id="importInfo"></p>
        <div class="table-scroll mb-3"><table class="table" id="mapTable"></table></div>
        <x-field label="Default country code" for="importCountry" help="Applied to numbers without a country code."><input class="form-control" id="importCountry" value="{{ $countryCode }}" inputmode="numeric"></x-field>
        <div class="text-danger mt-2" id="mapError" role="alert"></div>
    </div>
    <div id="importProgress" hidden>
        <div class="d-flex justify-content-between mb-1"><span id="progressText" aria-live="polite"></span><span class="num" id="progressPercent"></span></div>
        <div class="meter mb-3"><span id="progressBar" style="width: 0"></span></div>
        <div id="importResult"></div>
    </div>
    <x-slot:footer><button type="button" class="btn btn-default" data-bs-dismiss="modal">Close</button><button type="button" class="btn btn-primary" id="importNext">Upload and preview</button></x-slot:footer>
</x-modal>
@endsection
@push('scripts')<script src="{{ asset('js/contacts.js') }}"></script>@endpush
