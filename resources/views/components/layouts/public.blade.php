@props(['title' => config('app.name'), 'description' => config('app.name')])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}" data-theme="system">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? config('app.name') }}</title>
    {{-- Public but not for search engines: the profile owner opted into sharing a link, not into being indexed. --}}
    <meta name="robots" content="noindex, nofollow">
    <meta name="description" content="{{ $description ?? config('app.name') }}">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body class="pp-body">
    <header class="pp-nav">
        <a href="{{ route('home') }}" class="brand"><span class="logo">G</span>{{ config('app.name') }}</a>
        <nav class="pp-nav-actions">
            @auth
                <a class="btn secondary" href="{{ route('dashboard') }}">{{ __('Dashboard') }}</a>
            @else
                <a class="btn secondary" href="{{ route('login') }}">{{ __('Sign in') }}</a>
                <a class="btn" href="{{ route('register') }}">{{ __('Create your profile') }}</a>
            @endauth
        </nav>
    </header>
    <main id="main" class="pp-main">
        {{ $slot }}
    </main>
    <footer class="pp-footer">
        <span>{{ config('app.name') }}</span>
        <span class="muted">{{ __('Shared by its owner. Not indexed by search engines.') }}</span>
    </footer>
</body>
</html>
