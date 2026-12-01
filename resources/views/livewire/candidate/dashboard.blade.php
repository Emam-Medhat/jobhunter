<div>
    <h1>Welcome, {{ auth()->user()->name }}</h1>
    <section class="cards">
        <div class="card"><span class="muted">Profile completion</span><strong class="big">{{ $completion }}%</strong>
            <div class="bar"><span style="width: {{ $completion }}%"></span></div>
            <a href="{{ route('profile') }}">Complete your profile</a></div>
        <div class="card" data-testid="dash-cvs"><span class="muted">My CVs</span><strong class="big">{{ $cvs->count() }}</strong>
            @if($default)<p>Default: {{ $default->label ?: $default->original_name }} (v{{ $default->version }})</p>@endif
            <a href="{{ route('cvs') }}">Manage CVs</a></div>
        <div class="card" data-testid="dash-analysis"><span class="muted">CV analysis</span>
            @if($latest)
                <p>CV quality <strong>{{ $latest->result['quality_score'] }}</strong>/100 &middot; ATS <strong>{{ $latest->result['ats_score'] }}</strong>/100</p>
                <p class="muted">AI estimate, not a verdict. Level: {{ $latest->result['professional_level'] }}.</p>
            @else<p class="muted">No finished analysis yet. Open a CV and run an analysis (needs an AI provider set up by the site admin).</p>@endif
        </div>
    </section>
    <div class="cols">
    <section class="card" data-testid="dash-matches"><h2>Recommended jobs</h2>
        @forelse($matches as $m)<p><a href="{{ route('jobs.show', $m->job_id) }}">{{ $m->job->title }}</a> &middot; {{ $m->job->company_name }} &middot; <strong>{{ $m->score }}%</strong></p>
        @empty<p class="muted">No match scores yet. Upload a CV or complete your profile, then open <a href="{{ route('matches') }}">Recommended jobs</a>.</p>@endforelse
        @if($matches->isNotEmpty())<p><a href="{{ route('matches') }}">See all matches</a></p>@endif
    </section>
    <section class="card" data-testid="dash-missing"><h2>Missing skills</h2>
        @forelse($missing as $skill => $n)<span class="chip">{{ $skill }} ({{ $n }})</span> @empty<p class="muted">Nothing to show yet.</p>@endforelse
        @if($missing->isNotEmpty())<p class="muted">Skills most often asked for by your top matches that your CV does not show.</p>@endif
    </section>
    <section class="card" data-testid="dash-versions"><h2>CV versions</h2>
        @forelse($cvs as $c)<p>v{{ $c->version }} &middot; {{ $c->label ?: $c->original_name }} @if($c->derived_from_cv_id)<span class="muted">(tailored from v{{ $cvs->firstWhere('id', $c->derived_from_cv_id)?->version ?? '?' }})</span>@endif @if($c->is_default)<strong>default</strong>@endif</p>
        @empty<p class="muted">No CVs uploaded.</p>@endforelse
    </section>
    <section class="card" data-testid="dash-history"><h2>Analysis history</h2>
        @forelse($history as $h)<p>{{ $h->created_at->toDayDateTimeString() }} &middot; {{ $h->status }} @if($h->status === 'ok') &middot; quality {{ $h->result['quality_score'] }}, ATS {{ $h->result['ats_score'] }}@elseif($h->error) &middot; {{ $h->error }}@endif</p>
        @empty<p class="muted">No analyses yet.</p>@endforelse
    </section>
    </div>
</div>
