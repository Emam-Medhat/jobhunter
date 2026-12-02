<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    @livewireStyles
</head>
<body>
@php
    $item = fn ($route, $label, $icon, $match = null) => ['route' => $route, 'label' => $label, 'icon' => $icon, 'match' => $match ?? $route];
    $main = [
        $item('dashboard', 'Dashboard', 'home'), $item('jobs', 'Jobs', 'briefcase'), $item('matches', 'Recommended jobs', 'star'),
        $item('applications', 'Applications', 'merge'), $item('companies', 'Companies', 'globe', 'companies*'), $item('market', 'Market', 'list'), $item('cvs', 'My CVs', 'file', 'cvs*'), $item('profile', 'My profile', 'user'),
    ];
    $account = [$item('settings.security', 'Security', 'lock'), $item('settings.notifications', 'Notifications', 'star'), $item('my-plan', 'My plan', 'star'), $item('settings.privacy', 'Privacy & data', 'shield')];
    $admin = [
        $item('admin.overview', 'Overview', 'grid'), $item('admin.users', 'Users', 'users'), $item('admin.sources', 'Sources', 'globe'),
        $item('admin.credentials', 'Credentials', 'key'), $item('admin.settings', 'System settings', 'sliders'),
        $item('admin.merges', 'Merged jobs', 'merge'), $item('admin.job-intelligence', 'Job intelligence', 'grid'), $item('admin.ai-usage', 'AI usage', 'sliders'), $item('admin.company-reviews', 'Company reviews', 'globe'), $item('admin.audit', 'Audit logs', 'list'),
        $item('admin.health', 'System health', 'grid'), $item('admin.queue', 'Queue', 'list'), $item('admin.scheduler', 'Scheduler', 'list'),
        $item('admin.failed-jobs', 'Failed jobs', 'list'), $item('admin.source-health', 'Source health', 'globe'), $item('admin.usage', 'Usage', 'grid'),
        $item('admin.plans', 'Plans', 'list'), $item('admin.invoices', 'Invoices', 'list'),
    ];
@endphp
<input type="checkbox" id="nav-toggle" class="nav-toggle" aria-label="Toggle menu" data-testid="nav-toggle">
<div class="shell">
    <header class="topbar">
        <label for="nav-toggle" class="menu-btn" aria-hidden="true"><x-icon name="menu"/></label>
        <a href="{{ route('dashboard') }}" class="brand"><span class="logo">G</span>{{ config('app.name') }}</a>
        <span class="topbar-user">{{ auth()->user()->name }}</span>
    </header>
    <label for="nav-toggle" class="scrim" aria-hidden="true"></label>
    <aside class="sidebar" aria-label="Main navigation">
        <a href="{{ route('dashboard') }}" class="brand"><span class="logo">G</span>{{ config('app.name') }}</a>
        <nav>
            <span class="nav-label">Main menu</span>
            @foreach($main as $i)<a href="{{ route($i['route']) }}" @class(['active' => request()->routeIs($i['match'])])><x-icon :name="$i['icon']"/>{{ $i['label'] }}</a>@endforeach
            <span class="nav-label">Account</span>
            @foreach($account as $i)<a href="{{ route($i['route']) }}" @class(['active' => request()->routeIs($i['match'])])><x-icon :name="$i['icon']"/>{{ $i['label'] }}</a>@endforeach
            @if(auth()->user()->isStaff())
                <span class="nav-label">Administration</span>
                @foreach($admin as $i)<a href="{{ route($i['route']) }}" @class(['active' => request()->routeIs($i['match'])])><x-icon :name="$i['icon']"/>{{ $i['label'] }}</a>@endforeach
            @endif
        </nav>
        <div class="sidebar-user">
            <span class="avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span>
            <div><strong>{{ auth()->user()->name }}</strong><small>{{ auth()->user()->getRoleNames()->first() }}</small></div>
            <form method="POST" action="{{ route('logout') }}">@csrf<button class="link" type="submit" title="Log out"><x-icon name="logout"/><span>Log out</span></button></form>
        </div>
    </aside>
    <main class="content">{{ $slot }}</main>
</div>
@livewireScripts
</body>
</html>
