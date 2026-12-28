@extends('layouts.app')
@section('title', 'Profile & security')
@section('content')
<x-page-header title="Profile & security" />
<div class="row g-3 row-fill">
    <div class="col-lg-6"><form method="POST" action="{{ route('profile.update') }}" class="panel panel-form">@csrf @method('PATCH')<div class="panel-head"><h2>Your details</h2></div><div class="panel-body field-grid">
        <x-field label="Full name" for="name" class="full"><input id="name" name="name" class="form-control" value="{{ old('name', auth()->user()->name) }}" autocomplete="name">@error('name')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror</x-field>
        <x-field label="Email address" for="email" class="full"><input id="email" name="email" type="email" class="form-control" value="{{ old('email', auth()->user()->email) }}" autocomplete="email">@error('email')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror</x-field>
        <div class="full"><button type="submit" class="btn btn-primary">Save details</button></div>
    </div></form></div>
    <div class="col-lg-6"><form method="POST" action="{{ route('password.update') }}" class="panel panel-form" data-reset-on-success>@csrf @method('PUT')<div class="panel-head"><h2>Change password</h2></div><div class="panel-body field-grid">
        <x-field label="Current password" for="current_password" class="full"><input id="current_password" name="current_password" type="password" class="form-control" autocomplete="current-password">@error('current_password')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror</x-field>
        <x-field label="New password" for="new_password"><input id="new_password" name="password" type="password" class="form-control" autocomplete="new-password">@error('password')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror</x-field>
        <x-field label="Confirm new password" for="password_confirmation"><input id="password_confirmation" name="password_confirmation" type="password" class="form-control" autocomplete="new-password"></x-field>
        <div class="full"><button type="submit" class="btn btn-primary">Change password</button></div>
    </div></form></div>
</div>
<section class="panel">
    <div class="panel-head"><div><h2>Signed-in devices</h2><p>Sign out everywhere else if you do not recognise one</p></div><button type="button" class="btn btn-default" data-bs-toggle="modal" data-bs-target="#sessionsModal">Sign out other devices</button></div>
    @if ($sessions->isEmpty())<div class="empty">Device details are only available with the database session driver.</div>@else
        <ul class="list-rows">@foreach ($sessions as $session)<li><div class="grow"><div class="truncate">{{ $session['agent'] ?: 'Unknown browser' }}</div><div class="small-text muted">{{ $session['ip'] }} · active {{ $session['last_active'] }}</div></div>@if ($session['is_current'])<x-status value="active" label="This device" />@endif</li>@endforeach</ul>
    @endif
</section>
<div class="modal fade" id="sessionsModal" tabindex="-1" aria-labelledby="sessionsTitle"><div class="modal-dialog modal-dialog-centered modal-sm"><form class="modal-content" method="POST" action="{{ route('profile.sessions.destroy') }}" data-ajax data-reset-on-success>@csrf @method('DELETE')
    <div class="modal-header"><h2 class="modal-title" id="sessionsTitle">Sign out other devices</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
    <div class="modal-body"><x-field label="Your password" for="sessionPassword"><input class="form-control" type="password" id="sessionPassword" name="current_password" autocomplete="current-password"></x-field></div>
    <div class="modal-footer"><button type="submit" class="btn btn-primary">Sign out other devices</button></div>
</form></div></div>
@endsection
