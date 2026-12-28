@php
    $user = auth()->user();
    $isCompanyAdmin = $user->hasRole('Admin') && ! $user->hasRole('Super Admin');
    // [label, route, icon, active pattern, required permissions (any), or null for everyone]
    $sections = [
        '' => [['Dashboard', 'dashboard', 'gauge', 'dashboard', null]],
        'Campaigns' => [
            ['Campaigns', 'campaigns.index', 'bullhorn', 'campaigns.*', ['view']],
            ['Messages', 'messages.index', 'list-check', 'messages.*', ['view']],
            ['Templates', 'templates.index', 'file-lines', 'templates.*', ['view']],
            ['Reports', 'reports.index', 'chart-column', 'reports.*', ['view reports']],
        ],
        'Contacts' => [
            ['Contact lists', 'pools.index', 'address-book', 'pools.*', ['view']],
            ['Inactive contacts', 'suppressions.index', 'user-slash', 'suppressions.*', ['view']],
        ],
        'Workspace' => [
            ['WhatsApp connections', 'connectors.index', 'plug', 'connectors.*', ['manage connectors', 'manage instances']],
            ['Queue', 'queue.index', 'layer-group', 'queue.*', ['manage queue']],
            ['System health', 'health.index', 'heart-pulse', 'health.*', ['manage settings']],
            ['Activity log', 'activity.index', 'clock-rotate-left', 'activity.*', ['view activity logs']],
        ],
        'Manage' => [
            ['Companies', 'administration.companies.index', 'building', 'administration.companies.*', $user->hasRole('Super Admin') ? null : ['__super_admin_only__']],
            ['Users', 'administration.users.index', 'users', 'administration.users.*', ['manage users']],
            ['Roles', 'administration.roles.index', 'shield-halved', 'administration.roles.*', ['manage roles']],
            ['Permissions', 'administration.permissions.index', 'key', 'administration.permissions.*', ['manage permissions']],
            ['Settings', 'settings.edit', 'gear', 'settings.*', ['manage settings']],
        ],
    ];
    if ($isCompanyAdmin) {
        $sections = [
            '' => [['Dashboard', 'dashboard', 'gauge', 'dashboard', null]],
            'Campaigns' => [
                ['Campaigns', 'campaigns.index', 'bullhorn', 'campaigns.*', ['view']],
                ['Messages', 'messages.index', 'list-check', 'messages.*', ['view']],
                ['Templates', 'templates.index', 'file-lines', 'templates.*', ['view']],
                ['Reports', 'reports.index', 'chart-column', 'reports.*', ['view reports']],
            ],
            'Contacts' => [
                ['Contact lists', 'pools.index', 'address-book', 'pools.*', ['view']],
                ['Inactive contacts', 'suppressions.index', 'user-slash', 'suppressions.*', ['view']],
            ],
            'Workspace' => [['WhatsApp connections', 'connectors.index', 'plug', 'connectors.*', ['manage connectors', 'manage instances']]],
            'Company' => [['Company settings', 'settings.edit', 'gear', 'settings.*', ['manage settings']]],
        ];
    }
@endphp
<aside class="sidebar" id="sidebar">
    <a class="brand" href="{{ route('dashboard') }}">@include('layouts.brand')</a>
    <nav class="sidebar-nav" aria-label="Main navigation">
        @foreach ($sections as $title => $links)
            @php($visible = array_filter($links, fn ($link) => $link[4] === null || $user->canAny($link[4])))
            @continue($visible === [])
            @if ($title)<div class="nav-title">{{ $title }}</div>@endif
            @foreach ($visible as [$label, $route, $icon, $pattern])
                <a class="nav-item-link {{ request()->routeIs($pattern) ? 'active' : '' }}" href="{{ route($route) }}" title="{{ $label }}" @if(request()->routeIs($pattern)) aria-current="page" @endif><i class="fa-solid fa-{{ $icon }}"></i><span>{{ $label }}</span></a>
            @endforeach
        @endforeach
    </nav>
    <div class="sidebar-user">
        <span class="avatar">{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</span>
        <span><strong>{{ $user->name }}</strong><small>{{ $user->getRoleNames()->first() ?? 'Team member' }}</small></span>
        <a href="{{ route('profile.edit') }}" aria-label="Profile settings"><i class="fa-solid fa-gear"></i></a>
    </div>
</aside>
