<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    @livewireStyles
</head>
<body class="guest">
    <main class="auth-card">
        <a href="{{ route('home') }}" class="brand"><span class="logo">G</span>{{ config('app.name') }}</a>
        {{ $slot }}
    </main>
    @livewireScripts
</body>
</html>
