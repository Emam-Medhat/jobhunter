<div class="dash">
    <header class="dash-head">
        <div>
            <span class="eyebrow">{{ __('Your workspace') }}</span>
            <h1>{!! __('Welcome back, :name', ['name' => '<bdi>'.e(auth()->user()->name).'</bdi>']) !!}</h1>
            <p class="muted">{{ __('Here is where your search stands today. Everything below is your own data.') }}</p>
        </div>
        <div class="dash-head-actions">
            <a class="btn" href="{{ route('jobs') }}"><x-icon name="search"/>{{ __('Browse jobs') }}</a>
            <a class="btn secondary" href="{{ route('applications') }}"><x-icon name="merge"/>{{ __('Applications') }}</a>
        </div>
    </header>


    <section class="card" data-testid="setup-checklist" aria-label="{{ __('Getting started') }}">
        @if (count($setupTodo))
            <h2>{{ __('Finish setting up') }}</h2>
            <p class="muted">{{ trans_choice(':count step left|:count steps left', count($setupTodo), ['count' => count($setupTodo)]) }}</p>
            <ul>
                @foreach ($setupTodo as $step)
                    <li data-testid="setup-{{ $step['key'] }}"><a href="{{ $step['route'] }}">{{ $step['label'] }}</a></li>
                @endforeach
            </ul>
        @else
            <p class="muted" data-testid="setup-done">{{ __('Setup complete: headline added, CV uploaded and a search saved.') }}</p>
        @endif
    </section>

    <section class="dash-stats" aria-label="{{ __('Your numbers') }}">
        <a class="dash-stat" href="{{ route('applications') }}" data-testid="dash-stat-applications">
            <span class="muted">{{ __('In your pipeline') }}</span>
            <strong>{{ $counts['applications'] }}</strong>
            <small>{{ trans_choice(':count active|:count active', $counts['active'], ['count' => $counts['active']]) }}</small>
        </a>
        <a class="dash-stat" href="{{ route('matches') }}" data-testid="dash-stat-matches">
            <span class="muted">{{ __('Scored matches') }}</span>
            <strong>{{ $counts['matches'] }}</strong>
            <small>{{ __('from your profile') }}</small>
        </a>
        <a class="dash-stat" href="{{ route('jobs') }}" data-testid="dash-stat-saved">
            <span class="muted">{{ __('Saved jobs') }}</span>
            <strong>{{ $counts['saved'] }}</strong>
            <small>{{ __('waiting for a look') }}</small>
        </a>
        <a class="dash-stat" href="{{ route('notifications') }}" data-testid="dash-stat-unread">
            <span class="muted">{{ __('Unread alerts') }}</span>
            <strong>{{ $counts['unread'] }}</strong>
            <small>{{ __('not opened yet') }}</small>
        </a>
    </section>
    @if($interviews->isNotEmpty())
        <section class="card" data-testid="dash-interviews">
            <h2>{{ __('Upcoming interviews') }}</h2>
            <ul>
                @foreach($interviews as $iv)
                    <li data-testid="dash-interview-{{ $iv->id }}">
                        <strong>{{ $iv->application?->title ?? __('Interview') }}</strong>@if($iv->application?->company_name) &middot; {{ $iv->application->company_name }}@endif
                        &middot; {{ \App\Support\Dates::format($iv->scheduled_at) }}
                        &middot; {{ \App\Support\Labels::label('interview_kind', $iv->kind) }}
                    </li>
                @endforeach
            </ul>
            <a class="btn secondary" href="{{ route('applications') }}">{{ __('Open pipeline') }}</a>
        </section>
    @endif


    <section class="cards">
        <div class="card" data-testid="dash-profile"><span class="muted">{{ __('Profile completion') }}</span><strong class="big">{{ $completion }}%</strong>
            <div class="bar"><span style="width: {{ $completion }}%"></span></div>
            @if($completion < 100)<a href="{{ route('profile') }}">{{ __('Complete your profile') }}</a>@endif</div>
        <div class="card" data-testid="dash-cvs"><span class="muted">{{ __('My CVs') }}</span><strong class="big">{{ $cvs->count() }}</strong>
            @if($default)<p>{{ __('Default: :label (v:version)', ['label' => $default->label ?: $default->original_name, 'version' => $default->version]) }}</p>@endif
            <a href="{{ route('cvs') }}">{{ __('Manage CVs') }}</a></div>
        <div class="card" data-testid="dash-analysis"><span class="muted">{{ __('CV analysis') }}</span>
            @if($latest)
                <p>{{ __('CV quality') }} <strong>{{ $latest->result['quality_score'] }}</strong>{{ __('/100 &middot; ATS') }} <strong>{{ $latest->result['ats_score'] }}</strong>/100</p>
                <p class="muted">{{ __('AI estimate, not a verdict. Level: :level.', ['level' => $latest->result['professional_level']]) }}</p>
            @else<p class="muted">{{ __('No finished analysis yet. Open a CV and run an analysis (needs an AI provider set up by the site admin).') }}</p>@endif
        </div>
    </section>

    <div class="cols">
    <section class="card" data-testid="dash-applications">
        <div class="card-head"><h2>{{ __('Recent applications') }}</h2><a href="{{ route('applications') }}">{{ __('Open pipeline') }} <span class="arrow" aria-hidden="true">&rarr;</span></a></div>
        @forelse($applications as $app)
            <div class="dash-app">
                <div>
                    @if($app->job_id)<a href="{{ route('jobs.show', $app->job_id) }}">{{ $app->title ?: $app->job?->title }}</a>@else{{ $app->title }}@endif
                    <small class="muted">{{ $app->company_name ?: $app->job?->company_name }}</small>
                </div>
                <span class="chip">{{ __(\App\Models\Application::STAGES[$app->stage] ?? $app->stage) }}</span>
            </div>
        @empty
            <p class="muted">{{ __('Nothing in the pipeline yet. When you find a role, track it from the job page.') }}</p>
        @endforelse
    </section>
    <section class="card" data-testid="dash-matches"><div class="card-head"><h2>{{ __('Recommended jobs') }}</h2>@if($matches->isNotEmpty())<a href="{{ route('matches') }}">{{ __('See all') }} <span class="arrow" aria-hidden="true">&rarr;</span></a>@endif</div>
        @forelse($matches as $m)<p><a href="{{ route('jobs.show', $m->job_id) }}">{{ $m->job->title }}</a> &middot; {{ $m->job->company_name }} &middot; <strong>{{ $m->score }}%</strong></p>
        @empty<p class="muted">{{ __('No match scores yet. Upload a CV or complete your profile, then open') }} <a href="{{ route('matches') }}">{{ __('Recommended jobs') }}</a>.</p>@endforelse
    </section>
    <section class="card" data-testid="dash-missing"><h2>{{ __('Missing skills') }}</h2>
        @forelse($missing as $skill => $n)<span class="chip">{{ $skill }} ({{ $n }})</span> @empty<p class="muted">{{ __('Nothing to show yet.') }}</p>@endforelse
        @if($missing->isNotEmpty())<p class="muted">{{ __('Skills most often asked for by your top matches that your CV does not show.') }}</p>@endif
    </section>
    <section class="card" data-testid="dash-versions"><h2>{{ __('CV versions') }}</h2>
        @forelse($cvs as $c)<p>{{ __('v') }}{{ $c->version }} &middot; {{ $c->label ?: $c->original_name }} @if($c->derived_from_cv_id)<span class="muted">{{ __('(tailored from v:version)', ['version' => $cvs->firstWhere('id', $c->derived_from_cv_id)?->version ?? '?']) }}</span>@endif @if($c->is_default)<strong>{{ __('default') }}</strong>@endif</p>
        @empty<p class="muted">{{ __('No CVs uploaded.') }}</p>@endforelse
    </section>
    <section class="card" data-testid="dash-history"><h2>{{ __('Analysis history') }}</h2>
        @forelse($history as $h)<p>{{ \App\Support\Dates::format($h->created_at) }} &middot; {{ \App\Support\Labels::label('ai_status', $h->status) }} @if($h->status === 'ok') {{ __('&middot; quality') }} {{ $h->result['quality_score'] }}{{ __(', ATS') }} {{ $h->result['ats_score'] }}@elseif($h->error) &middot; {{ $h->error }}@endif</p>
        @empty<p class="muted">{{ __('No analyses yet.') }}</p>@endforelse
    </section>
    </div>
</div>
