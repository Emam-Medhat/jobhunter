<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ config('app.name') }}</title><link rel="stylesheet" href="{{ asset('css/app.css') }}"></head>
<body class="guest"><main class="auth-card">
<span class="brand">{{ config('app.name') }}</span>
<p>Track jobs, match them to your profile, and manage your applications in one place.</p>
@auth <a class="btn" href="{{ route('dashboard') }}">Open dashboard</a>
@else <a class="btn" href="{{ route('login') }}">Sign in</a> <a class="btn secondary" href="{{ route('register') }}">Create account</a> @endauth
</main></body></html>
