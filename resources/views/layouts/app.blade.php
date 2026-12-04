<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}" data-theme="{{ auth()->user()->theme ?? 'system' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? config('app.name') }}</title>
    <meta name="robots" content="noindex, nofollow">
    <link rel="canonical" href="{{ url()->current() }}">
    <meta property="og:site_name" content="{{ config('app.name') }}">
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ $title ?? config('app.name') }}">
    <meta property="og:url" content="{{ url()->current() }}">
    @include('partials.styles')
    @livewireStyles
</head>
<body>
<a class="skip-link" href="#main">{{ __('Skip to content') }}</a>
@php
    $item = fn ($route, $label, $icon, $match = null) => ['route' => $route, 'label' => $label, 'icon' => $icon, 'match' => $match ?? $route];
    $unreadNotifications = auth()->check() ? auth()->user()->visibleUnreadCount() : 0;
    $unreadMessages = auth()->check() ? \App\Services\Messaging\Messaging::unreadCount(auth()->user()) : 0;
    $main = [
        $item('dashboard', __('Dashboard'), 'home'), $item('jobs', __('Jobs'), 'briefcase'), $item('feed', __('Feed'), 'merge'), $item('connections', __('Connections'), 'users'), $item('notifications', __('Notifications'), 'bell'), $item('matches', __('Recommended jobs'), 'star'), $item('saved-searches', __('Saved searches'), 'list'),
        $item('applications', __('Applications'), 'merge'), $item('messages', __('Messages'), 'message', 'messages*'), $item('companies', __('Companies'), 'globe', 'companies*'), $item('market', __('Market'), 'list'), $item('cvs', __('My CVs'), 'file', 'cvs*'), $item('profile', __('My profile'), 'user'),
    ];
    // Employer tools are for accounts that run a company (or staff); a plain candidate account does not see them.
    if (auth()->check() && (auth()->user()->isStaff() || \App\Models\Company::where('owner_user_id', auth()->id())->orWhereIn('id', \App\Models\EmployerMember::select('company_id')->where('user_id', auth()->id()))->exists())) {
        array_splice($main, 11, 0, [$item('employer.dashboard', __('Employer'), 'briefcase', 'employer.*')]);
    }
    $account = [$item('settings.security', __('Security'), 'lock'), $item('settings.notifications', __('Notification settings'), 'sliders'), $item('my-plan', __('My plan'), 'star'), $item('settings.privacy', __('Privacy & data'), 'shield'), $item('settings.appearance', __('Appearance'), 'sliders'), $item('settings.api', __('API tokens'), 'key')];
    $admin = [
        $item('admin.overview', __('Overview'), 'grid'), $item('admin.analytics', __('Analytics'), 'grid'), $item('admin.users', __('Users'), 'users'), $item('admin.sources', __('Sources'), 'globe'),
        $item('admin.credentials', __('Credentials'), 'key'), $item('admin.settings', __('System settings'), 'sliders'),
        $item('admin.merges', __('Merged jobs'), 'merge'), $item('admin.job-intelligence', __('Job intelligence'), 'grid'), $item('admin.ai-usage', __('AI usage'), 'sliders'), $item('admin.company-reviews', __('Company reviews'), 'globe'), $item('admin.verifications', __('Verification requests'), 'check'), $item('admin.audit', __('Audit logs'), 'list'), $item('admin.moderation', __('Moderation'), 'shield'),
        $item('admin.health', __('System health'), 'grid'), $item('admin.queue', __('Queue'), 'list'), $item('admin.scheduler', __('Scheduler'), 'list'),
        $item('admin.failed-jobs', __('Failed jobs'), 'list'), $item('admin.source-health', __('Source health'), 'globe'), $item('admin.usage', __('Usage'), 'grid'),
        $item('admin.plans', __('Plans'), 'list'), $item('admin.invoices', __('Invoices'), 'list'),
    ];
@endphp
<input type="checkbox" id="nav-toggle" class="nav-toggle" aria-label="{{ __('Toggle menu') }}" data-testid="nav-toggle">
<div class="shell">
    <header class="topbar">
        <label for="nav-toggle" class="menu-btn" aria-hidden="true"><x-icon name="menu"/></label>
        <a href="{{ route('dashboard') }}" class="brand"><span class="logo">{{ __('G') }}</span>{{ config('app.name') }}</a>
        <span class="topbar-user">{{ auth()->user()->name }}</span>
    </header>
    <label for="nav-toggle" class="scrim" aria-hidden="true"></label>
    <aside class="sidebar" aria-label="{{ __('Main navigation') }}">
        <a href="{{ route('dashboard') }}" class="brand"><span class="logo">{{ __('G') }}</span>{{ config('app.name') }}</a>
        <nav>
            <span class="nav-label">{{ __('Main menu') }}</span>
            @foreach($main as $i)<a href="{{ route($i['route']) }}" @class(['active' => request()->routeIs($i['match'])]) @if(request()->routeIs($i['match'])) aria-current="page"@endif @if($i['route'] === 'notifications') data-testid="nav-notifications" @endif><x-icon :name="$i['icon']"/>{{ $i['label'] }}@if($i['route'] === 'notifications' && $unreadNotifications > 0)<span class="nav-badge" data-testid="nav-notifications-badge">{{ $unreadNotifications > 99 ? '99+' : $unreadNotifications }}</span>@endif@if($i['route'] === 'messages' && $unreadMessages > 0)<span class="nav-badge" data-testid="nav-messages-badge">{{ $unreadMessages > 99 ? '99+' : $unreadMessages }}</span>@endif</a>@endforeach
            <span class="nav-label">{{ __('Account') }}</span>
            @foreach($account as $i)<a href="{{ route($i['route']) }}" @class(['active' => request()->routeIs($i['match'])]) @if(request()->routeIs($i['match'])) aria-current="page"@endif><x-icon :name="$i['icon']"/>{{ $i['label'] }}</a>@endforeach
            @if(auth()->user()->isStaff())
                <span class="nav-label">{{ __('Administration') }}</span>
                @foreach($admin as $i)<a href="{{ route($i['route']) }}" @class(['active' => request()->routeIs($i['match'])]) @if(request()->routeIs($i['match'])) aria-current="page"@endif><x-icon :name="$i['icon']"/>{{ $i['label'] }}</a>@endforeach
            @endif
        </nav>
        <div class="sidebar-foot">
        @php($sidebarPlan = \App\Services\Billing\Billing::planFor(auth()->user()))
        @if($sidebarPlan)
            <a class="upgrade-card" href="{{ route('my-plan') }}" data-testid="sidebar-plan">
                <x-icon name="star"/>
                <span><strong>{{ __($sidebarPlan->name) }}</strong><small>{{ __('See plans and upgrade') }}</small></span>
            </a>
        @endif
            <a href="{{ route('settings.security') }}" @class(['settings-link', 'active' => request()->routeIs('settings.*', 'my-plan')]) data-testid="sidebar-settings"><x-icon name="sliders"/>{{ __('Settings') }}</a>
            <span class="lang-switch" data-testid="lang-switch">
                @foreach(['en' => 'EN', 'ar' => 'ع'] as $code => $label)
                    <form method="POST" action="{{ route('language.switch', $code) }}">@csrf<button type="submit" @class(['active' => app()->getLocale() === $code]) data-testid="lang-{{ $code }}" @if(app()->getLocale() === $code) aria-current="true"@endif>{{ $label }}</button></form>
                @endforeach
            </span>
        <div class="sidebar-user">
            <span class="avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span>
            <div><strong>{{ auth()->user()->name }}</strong><small>{{ __(auth()->user()->getRoleNames()->first() ?? '') }}</small></div>
            <form method="POST" action="{{ route('logout') }}">@csrf<button class="link" type="submit" title="{{ __('Log out') }}" aria-label="{{ __('Log out') }}"><x-icon name="logout"/><span class="sr-only">{{ __('Log out') }}</span></button></form>
        </div>
        </div>
    </aside>
    <main class="content" id="main">@if(session()->has('recovery_left'))<p class="notice" role="status" data-testid="flash-status">{{ session('recovery_left') === 0 ? __('You used your last recovery code. Generate a new set in Security settings now.') : trans_choice(':count recovery code left. Generate a new set in Security settings if you lost your device.|:count recovery codes left. Generate a new set in Security settings if you lost your device.', (int) session('recovery_left'), ['count' => (int) session('recovery_left')]) }}</p>@endif{{ $slot }}</main>
</div>
@livewireScripts
<script src="{{ asset('js/stack-tables.js') }}" defer></script>
</body>
</html>
