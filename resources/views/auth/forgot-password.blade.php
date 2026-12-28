@extends('layouts.guest')
@section('title', 'Forgot password')
@section('content')
<h1>Reset your password</h1>
<div class="muted">Enter your email address. If an account exists, we send a reset link.</div>
@if (session('status'))<div class="note good mt-3"><i class="fa-solid fa-circle-check"></i><div>{{ session('status') }}</div></div>@endif
<form method="POST" action="{{ route('password.email') }}" class="auth-form" data-reset-on-success>
    @csrf
    <x-field label="Email address" for="email"><input id="email" name="email" type="email" value="{{ old('email') }}" class="form-control @error('email') is-invalid @enderror" required autofocus autocomplete="username">@error('email')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror</x-field>
    <button class="btn btn-primary" type="submit">Send reset link</button>
    <a class="text-center" href="{{ route('login') }}">Back to sign in</a>
</form>
@endsection
