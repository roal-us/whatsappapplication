@extends('layouts.app')
@section('title', 'Roles')
@section('content')
<x-page-header title="Role management" text="A role is a set of permissions that you assign to users."><button type="button" class="btn btn-primary" id="addRole"><i class="fa-solid fa-plus"></i>Add role</button></x-page-header>
<section class="panel"><table class="table" id="rolesTable"><thead><tr><th>Role</th><th class="text-end">Users</th><th class="text-end">Permissions</th><th></th></tr></thead></table></section>
<x-modal id="roleModal" title="Add role" :action="route('administration.roles.store')" table="#rolesTable" size="modal-lg" submit="Save role">
    <x-field label="Role name" for="roleName" required class="mb-3"><input class="form-control" id="roleName" name="name"></x-field>
    <div class="form-label">Permissions</div>
    <div class="check-grid">@foreach ($permissions as $permission)<label><input class="form-check-input" type="checkbox" name="permissions[]" value="{{ $permission }}">{{ ucfirst($permission) }}</label>@endforeach</div>
</x-modal>
@endsection
@push('scripts')<script src="{{ asset('js/roles.js') }}"></script>@endpush
