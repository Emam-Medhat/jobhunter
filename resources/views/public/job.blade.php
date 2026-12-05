<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $job->title }} - {{ $job->company_name }}</title>
    @include('partials.styles')
    @if($jsonLd)<script type="application/ld+json">{!! $jsonLd !!}</script>@endif
</head>
<body class="guest">
<main class="auth-card" data-testid="public-job">
    <h1>{{ $job->title }}</h1>
    <p>{{ $job->company_name }}@if($job->location) &middot; {{ $job->location }}@endif</p>
    <p>
        @if($job->workplace_type)<span class="badge">{{ \App\Support\Labels::label('workplace', $job->workplace_type) }}</span>@endif
        @if($job->employment_type)<span class="chip">{{ \App\Support\Labels::label('employment', $job->employment_type) }}</span>@endif
    </p>
    @include('partials.snapshot-notice')
    @if($job->published_at)<p class="muted"><bdi dir="ltr">{{ $job->published_at->toDateString() }}</bdi></p>@endif
    <div class="prose" dir="auto" style="text-align:start" data-testid="public-description">{!! nl2br(e(\Illuminate\Support\Str::limit(trim(strip_tags((string) $job->description)), 6000))) !!}</div>
    <p data-testid="public-attribution" class="muted">
        @foreach($sources as $s)
            {{ __('Source:') }} <a href="{{ $s['url'] }}" rel="noopener" target="_blank">{{ $s['name'] }}</a>@unless($loop->last), @endunless
        @endforeach
    </p>
    @foreach($sources as $s)
        <p><a class="btn" href="{{ $s['apply'] }}" rel="noopener" target="_blank" data-testid="public-apply-{{ $s['key'] }}">{{ __('View and apply on :source', ['source' => $s['name']]) }}</a></p>
    @endforeach
</main>
</body>
</html>
