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
<div class="shell">
    <aside class="sidebar">
        <a href="{{ route('dashboard') }}" class="brand">{{ config('app.name') }}</a>
        <nav>
            <span class="nav-label">Main menu</span>
            <a href="{{ route('dashboard') }}" @class(['active' => request()->routeIs('dashboard')])>Dashboard</a>
            <a href="{{ route('jobs') }}" @class(['active' => request()->routeIs('jobs')])>Jobs</a>
            <a href="{{ route('matches') }}" @class(['active' => request()->routeIs('matches')])>Recommended jobs</a>
            <a href="{{ route('cvs') }}" @class(['active' => request()->routeIs('cvs')])>My CVs</a>
            <a href="{{ route('profile') }}" @class(['active' => request()->routeIs('profile')])>My profile</a>
            <span class="nav-label">Account</span>
            <a href="{{ route('settings.security') }}" @class(['active' => request()->routeIs('settings.security')])>Security</a>
            <a href="{{ route('settings.privacy') }}" @class(['active' => request()->routeIs('settings.privacy')])>Privacy &amp; data</a>
            @if(auth()->user()->isStaff())
                <span class="nav-label">Administration</span>
                <a href="{{ route('admin.overview') }}" @class(['active' => request()->routeIs('admin.overview')])>Overview</a>
                <a href="{{ route('admin.users') }}" @class(['active' => request()->routeIs('admin.users')])>Users</a>
                <a href="{{ route('admin.sources') }}" @class(['active' => request()->routeIs('admin.sources')])>Sources</a>
                <a href="{{ route('admin.credentials') }}" @class(['active' => request()->routeIs('admin.credentials')])>Credentials</a>
                <a href="{{ route('admin.settings') }}" @class(['active' => request()->routeIs('admin.settings')])>System settings</a>
                <a href="{{ route('admin.merges') }}" @class(['active' => request()->routeIs('admin.merges')])>Merged jobs</a>
                <a href="{{ route('admin.audit') }}" @class(['active' => request()->routeIs('admin.audit')])>Audit logs</a>
            @endif
        </nav>
        <div class="sidebar-user">
            <div><strong>{{ auth()->user()->name }}</strong><small>{{ auth()->user()->getRoleNames()->first() }}</small></div>
            <form method="POST" action="{{ route('logout') }}">@csrf<button class="link" type="submit">Log out</button></form>
        </div>
    </aside>
    <main class="content">{{ $slot }}</main>
</div>
@livewireScripts
</body>
</html>
