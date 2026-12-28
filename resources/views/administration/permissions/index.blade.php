@extends('layouts.app')
@section('title', 'Permissions')
@section('content')
<x-page-header title="Permission registry" text="The application checks the built-in permissions. Custom ones only have an effect once code uses them."><button type="button" class="btn btn-primary" id="addPermission"><i class="fa-solid fa-plus"></i>Add permission</button></x-page-header>
<section class="panel"><table class="table" id="permissionsTable"><thead><tr><th>Permission</th><th class="text-end">Roles</th><th></th></tr></thead></table></section>
<x-modal id="permissionModal" title="Add permission" :action="route('administration.permissions.store')" table="#permissionsTable" submit="Save permission"><x-field label="Permission name" for="permissionName" required><input class="form-control" id="permissionName" name="name"></x-field></x-modal>
@endsection
@push('scripts')<script src="{{ asset('js/permissions.js') }}"></script>@endpush
