@extends('layouts.app')
@section('title', 'Contact pools')
@section('content')
<x-page-header title="Contact pools" text="Group contacts into lists that campaigns can target.">
    @can('create')<button type="button" class="btn btn-primary" id="addPool"><i class="fa-solid fa-plus"></i>New pool</button>@endcan
</x-page-header>
<section class="panel" id="poolsPanel" data-edit="{{ (int) auth()->user()->can('edit') }}" data-delete="{{ (int) auth()->user()->can('delete') }}">
    <table class="table" id="poolsTable"><thead><tr><th>Pool</th><th class="text-end">Submitted</th><th class="text-end">Valid</th><th class="text-end">Invalid</th><th class="text-end">Duplicate</th><th class="text-end">Opted in</th><th class="text-end">Inactive</th><th>Created</th><th></th></tr></thead></table>
</section>
<x-modal id="poolModal" title="New pool" :action="route('pools.store')" table="#poolsTable" submit="Save pool">
    <div class="field-grid">
        <x-field label="Name" for="poolName" required class="full"><input class="form-control" id="poolName" name="name" maxlength="150"></x-field>
        <x-field label="Description" for="poolDescription" class="full"><textarea class="form-control" id="poolDescription" name="description" rows="3"></textarea></x-field>
    </div>
</x-modal>
@endsection
@push('scripts')<script src="{{ asset('js/pools.js') }}"></script>@endpush
