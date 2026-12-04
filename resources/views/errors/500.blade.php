<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ __('Something went wrong') }}</title>
<style>body{margin:0;min-height:100vh;display:grid;place-items:center;font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;background:#f6f7fb;color:#13151b}main{max-width:28rem;padding:2rem;text-align:center}h1{font-size:1.5rem;margin:0 0 .5rem}p{color:#555a66;margin:0 0 1.25rem}a{color:#4f46e5}</style></head>
<body><main><h1>{{ __('Something went wrong') }}</h1><p>{{ __('Something went wrong on our side. Try again in a few minutes.') }}</p><a href="/">{{ __('Back to the home page') }}</a></main></body>
</html>
