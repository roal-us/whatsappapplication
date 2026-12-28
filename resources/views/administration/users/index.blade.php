@extends('layouts.app')
@section('title', 'Users')
@section('content')
<x-page-header title="User management" text="Create accounts, assign roles and control access."><button type="button" class="btn btn-primary" id="addUser"><i class="fa-solid fa-plus"></i>Add user</button></x-page-header>
<section class="panel">
    <div class="filters" id="userFilters"><select class="form-select" name="role" aria-label="Role"><option value="">All roles</option>@foreach ($roles as $role)<option>{{ $role }}</option>@endforeach</select><select class="form-select" name="active" aria-label="Status"><option value="">Any status</option><option value="1">Active</option><option value="0">Inactive</option></select></div>
    <table class="table" id="usersTable" data-self="{{ auth()->id() }}" data-activity="{{ (int) auth()->user()->can('view activity logs') }}"><thead><tr><th>User</th><th>Role</th><th>Company</th><th>Status</th><th>Last sign-in</th><th></th></tr></thead></table>
</section>
<x-modal id="userModal" title="Add user" :action="route('administration.users.store')" table="#usersTable" size="modal-lg" submit="Save user">
    <div class="field-grid">
        <x-field label="Full name" for="userName" required><input class="form-control" id="userName" name="name"></x-field>
        <x-field label="Email address" for="userEmail" required><input class="form-control" id="userEmail" name="email" type="email"></x-field>
        <x-field label="Password" for="userPassword" required class="password-field" help="At least 10 characters, including a letter."><input class="form-control" id="userPassword" name="password" type="password" autocomplete="new-password"></x-field>
        <x-field label="Confirm password" for="userPasswordConfirmation" required class="password-field"><input class="form-control" id="userPasswordConfirmation" name="password_confirmation" type="password" autocomplete="new-password"></x-field>
        <x-field label="Role" for="userRole" required><select class="form-select" id="userRole" name="role"><option value="">Choose a role</option>@foreach ($roles as $role)<option>{{ $role }}</option>@endforeach</select></x-field>
        <x-field label="Companies" for="userCompanies" required class="full" help="Users with more than one company can switch workspaces after signing in."><select class="form-select" id="userCompanies" name="company_ids[]" multiple size="{{ min(6, max(2, $companies->count())) }}" @disabled(! $canChooseCompanies)>@foreach($companies as $company)<option value="{{ $company->id }}" @selected(! $canChooseCompanies)>{{ $company->name }}</option>@endforeach</select>@if(! $canChooseCompanies) @foreach($companies as $company)<input type="hidden" name="company_ids[]" value="{{ $company->id }}">@endforeach @endif</x-field>
        <x-field label="Status" for="userActive"><select class="form-select" id="userActive" name="is_active"><option value="1">Active</option><option value="0">Inactive</option></select></x-field>
        @if ($permissions->isNotEmpty())<details class="full"><summary class="form-label">Extra permissions for this user only</summary><div class="check-grid mt-2">@foreach ($permissions as $permission)<label><input class="form-check-input" type="checkbox" name="permissions[]" value="{{ $permission }}">{{ ucfirst($permission) }}</label>@endforeach</div></details>@endif
    </div>
</x-modal>
<x-modal id="passwordModal" title="Reset password" action="" size="modal-sm" submit="Reset password">
    <x-field label="New password" for="resetPassword" class="mb-3"><input class="form-control" id="resetPassword" name="password" type="password" autocomplete="new-password"></x-field>
    <x-field label="Confirm password" for="resetConfirmation"><input class="form-control" id="resetConfirmation" name="password_confirmation" type="password" autocomplete="new-password"></x-field>
</x-modal>
@endsection
@push('scripts')<script src="{{ asset('js/users.js') }}"></script>@endpush
