{{-- Graphite: tokens are the single source (dark default, light and Arabic overrides inside it); the system file repeats the light values for "follow the OS"; app.css only uses them. --}}
{{-- Every link carries a version from the file itself: the host caches css for 30 days, so a replaced file without one keeps being served from cache. --}}
<link rel="stylesheet" href="{{ \App\Support\Assets::url('css/fonts.css') }}">
<link rel="stylesheet" href="{{ \App\Support\Assets::url('css/graphite-tokens.css') }}">
<link rel="stylesheet" href="{{ \App\Support\Assets::url('css/graphite-system-theme.css') }}">
<link rel="stylesheet" href="{{ \App\Support\Assets::url('css/app.css') }}">
