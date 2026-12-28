<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('layouts.head')
    <link href="https://cdn.datatables.net/2.3.4/css/dataTables.bootstrap5.min.css" rel="stylesheet">
    <link href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}" rel="stylesheet">
    <script>if (localStorage.getItem('sidebar') === 'collapsed') document.documentElement.classList.add('sidebar-collapsed');</script>
</head>
<body data-base-url="{{ url('/') }}" data-page-length="{{ $pageLength }}">
@include('layouts.sidebar')
<div class="sidebar-backdrop"></div>
<div class="main">
    <header class="topbar">
        <button type="button" class="icon-btn" id="sidebarToggle" aria-label="Toggle navigation"><i class="fa-solid fa-bars"></i></button>
        <div class="crumb">@yield('title', 'Dashboard')</div>
        <div class="topbar-end">
            @php($workspaceCompanies = auth()->user()->hasRole('Super Admin') ? \App\Models\Company::query()->where('is_active', true)->orderBy('name')->get() : auth()->user()->companies()->where('is_active', true)->orderBy('name')->get())
            @if($workspaceCompanies->count() > 1)
                @php($activeCompany = $workspaceCompanies->firstWhere('id', auth()->user()->activeCompanyId()) ?? $workspaceCompanies->first())
                <div class="dropdown workspace-switcher"><button class="btn btn-default dropdown-toggle" type="button" data-bs-toggle="dropdown"><i class="fa-regular fa-building"></i><span>{{ $activeCompany->name }}</span></button><div class="dropdown-menu dropdown-menu-end"><div class="dropdown-header">Switch workspace</div>@foreach($workspaceCompanies as $company)<form method="POST" action="{{ route('administration.companies.switch') }}">@csrf<input type="hidden" name="company_id" value="{{ $company->id }}"><button class="dropdown-item {{ $company->id === $activeCompany->id ? 'active' : '' }}"><span>{{ $company->name }}</span>@if($company->id === $activeCompany->id)<i class="fa-solid fa-check"></i>@endif</button></form>@endforeach</div></div>
            @elseif($workspaceCompanies->isNotEmpty())<span class="small-text muted d-none d-md-inline"><i class="fa-regular fa-building me-1"></i>{{ $workspaceCompanies->first()->name }}</span>@endif
            @if ($systemHealth)
                @php($healthLabels = ['ok' => 'All systems healthy', 'warning' => 'Needs attention', 'down' => 'System problem'])
                <a id="systemHealth" class="me-2 d-none d-sm-inline" href="{{ route('health.index') }}" title="System health"><x-status :value="$systemHealth" :label="$healthLabels[$systemHealth]" /></a>
            @endif
            <div class="dropdown">
                <button type="button" class="icon-btn" id="notificationToggle" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-label="Notifications"><i class="fa-regular fa-bell"></i><span class="count-dot" id="notificationCount" @if(! $unreadNotifications) hidden @endif>{{ min($unreadNotifications, 99) }}</span></button>
                <div class="dropdown-menu dropdown-menu-end notify-menu">
                    <div class="panel-head"><h2>Notifications</h2><button type="button" class="btn btn-sm btn-link p-0" data-read-all>Mark all as read</button></div>
                    <div id="notificationList" style="max-height: 380px; overflow-y: auto"></div>
                    <a class="d-block text-center p-2" href="{{ route('notifications.index') }}">View all</a>
                </div>
            </div>
            <div class="dropdown">
                <button type="button" class="user-button" data-bs-toggle="dropdown"><span class="avatar">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span><span class="d-none d-md-inline">{{ auth()->user()->name }}</span></button>
                <div class="dropdown-menu dropdown-menu-end">
                    <div class="px-2 py-1 small-text muted">{{ auth()->user()->getRoleNames()->first() ?? 'No role' }}</div>
                    <a class="dropdown-item" href="{{ route('profile.edit') }}"><i class="fa-regular fa-user"></i>Profile &amp; security</a>
                    <form method="POST" action="{{ route('logout') }}">@csrf<button class="dropdown-item"><i class="fa-solid fa-arrow-right-from-bracket"></i>Sign out</button></form>
                </div>
            </div>
        </div>
    </header>
    <main class="content">
        @if (session('status'))<div class="note good mb-3"><i class="fa-solid fa-circle-check"></i><div>{{ session('status') }}</div></div>@endif
        @yield('content')
    </main>
</div>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.datatables.net/2.3.4/js/dataTables.min.js"></script>
<script src="https://cdn.datatables.net/2.3.4/js/dataTables.bootstrap5.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.26.3/dist/sweetalert2.all.min.js"></script>
<script src="{{ asset('js/app.js') }}?v={{ filemtime(public_path('js/app.js')) }}"></script>
@if ($systemHealth)
<script>
    const healthLabels = @js($healthLabels);
    App.updateHealth = (status) => $('#systemHealth').html(App.badge(status, healthLabels[status]));
    @unless (request()->routeIs('health.index'))
        setTimeout(() => App.poll(async () => {
            const { data } = await App.request('GET', '/health?summary=1', null, { quiet: true });
            App.updateHealth(data.overall);
            return 30;
        }), 30000);
    @endunless
</script>
@endif
@stack('scripts')
</body>
</html>
