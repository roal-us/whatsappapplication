@extends('layouts.guest')
@section('title', 'Reset password')
@section('content')
<h1>Choose a new password</h1>
<div class="muted">At least 10 characters, including a letter.</div>
<form method="POST" action="{{ route('password.store') }}" class="auth-form">
    @csrf
    <input type="hidden" name="token" value="{{ $request->route('token') }}">
    <x-field label="Email address" for="email"><input class="form-control" id="email" name="email" type="email" value="{{ old('email', $request->email) }}" required autocomplete="username">@error('email')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror</x-field>
    <x-field label="New password" for="password"><input class="form-control" id="password" name="password" type="password" required autocomplete="new-password">@error('password')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror</x-field>
    <x-field label="Confirm password" for="password_confirmation"><input class="form-control" id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password"></x-field>
    <button class="btn btn-primary" type="submit">Reset password</button>
</form>
@endsection
