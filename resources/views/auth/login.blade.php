@extends('layouts.guest')
@section('title', 'Sign in')
@section('content')
<span class="auth-eyebrow">Welcome back</span>
<h1>Sign in to your account</h1>
<div class="muted">Enter your details to continue to your workspace.</div>
@if (session('status'))<div class="note mt-3"><i class="fa-solid fa-circle-info"></i><div>{{ session('status') }}</div></div>@endif
<form method="POST" action="{{ route('login.store') }}" class="auth-form">
    @csrf
    <x-field label="Email address" for="email"><input id="email" name="email" type="email" value="{{ old('email') }}" class="form-control @error('email') is-invalid @enderror" required autofocus autocomplete="username">@error('email')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror</x-field>
    <x-field label="Password" for="password"><input id="password" name="password" type="password" class="form-control @error('password') is-invalid @enderror" required autocomplete="current-password">@error('password')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror</x-field>
    @if ($captcha)<x-field label="Security check" for="captcha" help="Type the characters shown in the box."><div class="captcha-match"><strong aria-label="CAPTCHA code">{{ $captcha['code'] }}</strong><input class="form-control" id="captcha" name="captcha" maxlength="5" autocomplete="off" required placeholder="Enter code"></div><div data-error-for="captcha"></div>@error('captcha')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror</x-field>@endif
    <div class="d-flex justify-content-between">
        <label class="form-check m-0"><input class="form-check-input" type="checkbox" name="remember" value="1" @checked(old('remember'))><span class="form-check-label">Keep me signed in</span></label>
        <a href="{{ route('password.request') }}">Forgot password?</a>
    </div>
    <button class="btn btn-primary" type="submit">Sign in</button>
</form>
@endsection
