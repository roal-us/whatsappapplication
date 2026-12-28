<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('layouts.head')
    <link href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}" rel="stylesheet">
</head>
<body data-base-url="{{ url('/') }}">
<main class="auth-shell">
    <section class="auth-intro">
        <div class="auth-intro-inner">
            <div class="auth-intro-brand">@include('layouts.brand')</div>
            <div>
                <span class="auth-eyebrow">Campaign workspace</span>
                <h2>Connect, communicate and grow with confidence.</h2>
                <p>Manage contacts, WhatsApp connections and campaigns from one secure workspace.</p>
            </div>
            <ul class="auth-benefits">
                <li><i class="fa-solid fa-check"></i><span><strong>Simple campaign flow</strong>Build, review and send in clear steps.</span></li>
                <li><i class="fa-solid fa-check"></i><span><strong>Live delivery insight</strong>Follow every message from sent to read.</span></li>
                <li><i class="fa-solid fa-check"></i><span><strong>Built for teams</strong>Control access with roles and permissions.</span></li>
            </ul>
        </div>
    </section>
    <section class="guest">
        <div class="guest-card">
            <div class="guest-mobile-brand">@include('layouts.brand')</div>
            <div class="panel">@yield('content')</div>
        </div>
        <footer class="small-text muted">{{ $brandName }} · {{ date('Y') }}</footer>
    </section>
</main>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.26.3/dist/sweetalert2.all.min.js"></script>
<script src="{{ asset('js/app.js') }}?v={{ filemtime(public_path('js/app.js')) }}"></script>
@stack('scripts')
</body>
</html>
