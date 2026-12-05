<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}" data-theme="system">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name') }} {{ __('- every job, with the link that actually applies') }}</title>
    <meta name="description" content="{{ __('Search real job postings collected from company career sites and job boards. Every posting links back to the original application page.') }}">
    <link rel="canonical" href="{{ url('/') }}">
    <meta property="og:site_name" content="{{ config('app.name') }}">
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ config('app.name') }}">
    <meta property="og:description" content="{{ __('Search real job postings collected from company career sites and job boards. Every posting links back to the original application page.') }}">
    <meta property="og:url" content="{{ url('/') }}">
    @include('partials.styles')
</head>
<body class="landing-body">
<div class="landing">
    <header class="landing-nav">
        <a href="{{ route('home') }}" class="brand"><span class="logo">{{ __('G') }}</span><span class="brand-name">{{ config('app.name') }}</span></a>
        <nav class="landing-links">
            <a href="#how">{{ __('How it works') }}</a>
            <a href="#sources">{{ __('Sources') }}</a>
            <a href="#latest">{{ __('Latest jobs') }}</a>
        </nav>
        <details class="landing-menu" data-testid="landing-menu">
            <summary aria-label="{{ __('Toggle menu') }}"><x-icon name="menu"/></summary>
            <nav class="landing-menu-links">
                <a href="#how">{{ __('How it works') }}</a>
                <a href="#sources">{{ __('Sources') }}</a>
                <a href="#latest">{{ __('Latest jobs') }}</a>
            </nav>
        </details>
        <div class="landing-nav-actions">
            <span class="lang-switch" data-testid="lang-switch">
                @foreach(['en' => 'EN', 'ar' => 'ع'] as $code => $label)
                    <form method="POST" action="{{ route('language.switch', $code) }}">@csrf<button type="submit" @class(['active' => app()->getLocale() === $code]) data-testid="lang-{{ $code }}" @if(app()->getLocale() === $code) aria-current="true" @endif>{{ $label }}</button></form>
                @endforeach
            </span>
            @auth
                <a class="btn" href="{{ route('dashboard') }}">{{ __('Open dashboard') }}</a>
            @else
                <a class="btn secondary" href="{{ route('login') }}">{{ __('Sign in') }}</a>
                <a class="btn" href="{{ route('register') }}">{{ __('Create account') }}</a>
            @endauth
        </div>
    </header>

    <section class="landing-hero">
        <div class="landing-hero-copy">
            <span class="eyebrow">{{ __('Live catalogue, not a directory') }}</span>
            <h1>{{ __('Every job here links to the page where you actually apply.') }}</h1>
            <p class="lead">{{ __('Global Job Hunter collects postings from company career sites and job boards, keeps the source of every row, and sends you to the employer when you are ready to apply. It never applies for you.') }}</p>
            <form class="landing-search" method="GET" action="{{ route('jobs') }}" role="search">
                <label class="sr-only" for="landing-q">{{ __('Search jobs') }}</label>
                <x-icon name="search"/>
                <input id="landing-q" type="search" name="q" placeholder="{{ __('Job title, company or skill') }}" data-testid="landing-search">
                <button class="btn" type="submit">{{ __('Search jobs') }}</button>
            </form>
            <p class="landing-hint">
                @guest {{ __('Search is free. Create an account to save jobs, track applications and see your match score.') }} @endguest
                @auth {{ __('You are signed in - the search opens your jobs page with this query.') }} @endauth
            </p>
            @if($jobCount > 0)
                <ul class="landing-stats" data-testid="landing-stats">
                    <li><strong>{{ number_format($jobCount) }}</strong><span>{{ __('live jobs') }}</span></li>
                    @if($companyCount > 0)<li><strong>{{ number_format($companyCount) }}</strong><span>{{ __('companies') }}</span></li>@endif
                    @if($sources->isNotEmpty())<li><strong>{{ $sources->count() }}</strong><span>{{ __('job sources') }}</span></li>@endif
                </ul>
            @endif
            @include('partials.snapshot-notice')
        </div>
        <div class="landing-hero-art" aria-hidden="true">
            <div class="landing-card-preview">
                <div class="lcp-top"><span class="chip">{{ __('Remote') }}</span><span class="lcp-dot"></span></div>
                <div class="lcp-line w80"></div>
                <div class="lcp-line w55"></div>
                <div class="lcp-meta"><span class="lcp-pill"></span><span class="lcp-pill"></span></div>
                <div class="lcp-actions"><span class="lcp-btn"></span><span class="lcp-btn ghost"></span></div>
                <div class="lcp-note">{{ __('Original posting') }} <span class="arrow" aria-hidden="true">&rarr;</span></div>
            </div>
        </div>
    </section>

    <section class="landing-section" id="how">
        <h2>{{ __('How it works') }}</h2>
        <div class="landing-grid-3">
            <article class="landing-feature">
                <x-icon name="search"/>
                <h3>{{ __('Search one catalogue') }}</h3>
                <p>{{ __('Postings from several boards and career sites are merged into one record per job, so the same role does not show up five times.') }}</p>
            </article>
            <article class="landing-feature">
                <x-icon name="star"/>
                <h3>{{ __('See your match') }}</h3>
                <p>{{ __('Add your skills, experience and preferences and each job gets a match score built from your own profile, not from a guess.') }}</p>
            </article>
            <article class="landing-feature">
                <x-icon name="merge"/>
                <h3>{{ __('Track, then apply on the source') }}</h3>
                <p>{{ __('Keep a pipeline of what you applied to and where. When you apply, you do it on the employer site through the original link.') }}</p>
            </article>
        </div>
    </section>

    @if($latest->isNotEmpty())
        <section class="landing-section" id="latest">
            <div class="landing-section-head">
                <h2>{{ __('Recently published') }}</h2>
                <a href="{{ route('jobs') }}">{{ __('See all jobs') }} <span class="arrow" aria-hidden="true">&rarr;</span></a>
            </div>
            <div class="landing-jobs">
                @foreach($latest as $job)
                    <a class="landing-job" href="{{ route('jobs.show', $job) }}" data-testid="landing-job">
                        <strong>{{ $job->title }}</strong>
                        <span class="landing-job-company">{{ $job->company_name ?: __('Company not stated') }}</span>
                        <span class="landing-job-meta">
                            @if($job->location)<span>{{ $job->location }}</span>@endif
                            @if($job->workplace_type)<span class="chip">{{ \App\Support\Labels::label('workplace', $job->workplace_type) }}</span>@endif
                            @if($job->published_at)<span>{{ $job->published_at->format('M j, Y') }}</span>@endif
                        </span>
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    <section class="landing-section" id="sources">
        <h2>{{ __('Where the jobs come from') }}</h2>
        <p class="landing-lead">{{ __('Every row keeps the source that published it and the date it was last seen there. A posting that a source stops listing is marked expired instead of being deleted.') }}</p>
        @if($sources->isNotEmpty())
            <ul class="landing-sources">
                @foreach($sources as $source)
                    <li><strong>{{ $source->name }}</strong>@if($source->attribution_text)<span>{{ $source->attribution_text }}</span>@endif</li>
                @endforeach
            </ul>
        @else
            <p class="muted">{{ __('No job posting has been collected on this installation yet.') }}</p>
        @endif
    </section>

    <section class="landing-cta">
        <div>
            <h2>{{ __('Start with the catalogue that is already here') }}</h2>
            <p>{{ __('Free account, no card. Your applications stay yours: nothing is submitted without you.') }}</p>
        </div>
        <a class="btn" href="{{ route('register') }}">{{ __('Create your account') }}</a>
    </section>

    <footer class="landing-foot">
        <span>{{ config('app.name') }}</span>
        <nav>
            <a href="{{ route('login') }}">{{ __('Sign in') }}</a>
            <a href="{{ route('register') }}">{{ __('Create account') }}</a>
        </nav>
    </footer>
</div>
</body>
</html>
