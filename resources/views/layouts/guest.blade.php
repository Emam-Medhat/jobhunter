<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    @livewireStyles
</head>
<body class="guest">
    <main class="auth-card">
        <a href="{{ route('home') }}" class="brand"><span class="logo">{{ __('G') }}</span>{{ config('app.name') }}</a>
        {{ $slot }}
        <div class="auth-lang">
            <span class="lang-switch" data-testid="lang-switch">
                @foreach(['en' => 'EN', 'ar' => 'ع'] as $code => $label)
                    <form method="POST" action="{{ route('language.switch', $code) }}">@csrf<button type="submit" @class(['active' => app()->getLocale() === $code]) data-testid="lang-{{ $code }}" @if(app()->getLocale() === $code) aria-current="true" @endif>{{ $label }}</button></form>
                @endforeach
            </span>
        </div>
    </main>
    @livewireScripts
</body>
</html>
