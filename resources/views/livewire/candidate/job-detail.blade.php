<div>
    <p><a href="{{ route('jobs') }}">&larr; Back to jobs</a></p>
    <h1>{{ $job->title }}</h1>
    @if($job->status !== 'active')<p class="notice" data-testid="expired-note">This job is no longer listed by its sources ({{ $job->status }}). Check the original posting before applying.</p>@endif
    <p><strong>{{ $job->company_name }}</strong>@if($job->location) &middot; {{ $job->location }}@endif</p>
    <dl class="facts">
        <dt>Published</dt><dd data-testid="published">{{ $job->published_at?->toFormattedDateString() ?? 'Not stated by the source' }}</dd>
        <dt>First seen here</dt><dd>{{ $job->first_discovered_at?->toFormattedDateString() }}</dd>
        <dt>Last seen</dt><dd>{{ $job->last_seen_at?->toFormattedDateString() }}</dd>
        <dt>Workplace</dt><dd>{{ $job->workplace_type ?? 'Not stated' }}</dd>
        <dt>Job type</dt><dd>{{ $job->employment_type ? str_replace('_', ' ', $job->employment_type) : 'Not stated' }}</dd>
        <dt>Level</dt><dd>{{ $job->experience_level ? $job->experience_level.' (inferred from the title)' : 'Not stated' }}</dd>
        <dt>Country / city</dt><dd>{{ $job->country ?? 'Unknown' }}{{ $job->city ? ' / '.$job->city : '' }}</dd>
        <dt>Salary</dt><dd data-testid="salary">{{ $job->salary_max ? $job->salary_currency.' '.number_format($job->salary_min ?? 0).' to '.number_format($job->salary_max).($job->salary_period ? ' per '.$job->salary_period : ' (period not stated)').' (as stated by the source)' : 'Not stated' }}</dd>
        @if($job->salary_max_usd_year)<dt>Estimated in USD</dt><dd data-testid="salary-usd">About USD {{ number_format($job->salary_min_usd_year ?? 0) }} to {{ number_format($job->salary_max_usd_year) }} per year. This is an estimate: rate {{ rtrim(rtrim((string) $job->salary_fx_rate, '0'), '.') }} from {{ $job->salary_fx_source }}, dated {{ $job->salary_fx_date?->toDateString() }}.</dd>@endif
        @if($job->remote_eligibility)<dt>Remote eligibility</dt><dd data-testid="eligibility">{{ ['explicit_allowed' => 'Description explicitly allows candidates in a Gulf/Egypt country', 'country_mentioned' => 'Remote label names a Gulf/Egypt country, no explicit allowance', 'location_only' => 'Gulf/Egypt place named, remote eligibility not stated', 'other_regions' => 'Restricted to or listed for other regions', 'unknown' => 'Unknown'][$job->remote_eligibility] ?? $job->remote_eligibility }}. <small class="muted">Read from the posting text, not confirmed by the employer.@if($job->remote_eligibility_evidence) Evidence: "{{ $job->remote_eligibility_evidence }}".@endif</small></dd>@endif
        <dt>Completeness</dt><dd data-testid="completeness">{{ $job->completeness_score ?? 'n/a' }}/100 <small class="muted">(how many expected fields the posting fills in)</small></dd>
        <dt>Quality</dt><dd data-testid="quality">{{ $job->quality_score ?? 'n/a' }}/100 <small class="muted">(trust signals: freshness, several sources, direct apply link, stated salary, structure, no red flags)</small></dd>
        <dt>Last verified</dt><dd data-testid="verified">{{ $records->max('last_seen_at')?->toDayDateTimeString() ?? $job->last_seen_at?->toDayDateTimeString() }} <small class="muted">(when a source last listed it)</small></dd>
    </dl>
    <section class="card" data-testid="sources">
        <h3>Where this job was found</h3>
        @foreach($records as $r)
            <p data-source-record="{{ $r->id }}"><strong>{{ $r->source->attribution_text ?: 'Source: '.$r->source->name }}</strong><br>
                First seen {{ $r->first_seen_at->toFormattedDateString() }}, last seen {{ $r->last_seen_at->toFormattedDateString() }}.
                <a href="{{ $r->original_url }}" target="_blank" rel="noopener noreferrer nofollow">View original posting</a></p>
        @endforeach
        @if($records->count() > 1)<p class="muted">Listed by {{ $records->count() }} sources and shown once.</p>@endif
    </section>
    <p><a href="{{ route('jobs.tailor', $job) }}" data-testid="tailor-for-job">Tailor my CV for this job</a> &middot; <a href="{{ route('jobs.ai', $job) }}" data-testid="ai-tools">AI career tools</a></p>
    <p class="actions"><button type="button" wire:click="track" data-testid="track-app">Track in my applications</button> @if($trackMessage)<span data-testid="track-message">{{ $trackMessage }}</span> <a href="{{ route('applications') }}">Open</a>@endif</p>
    <p class="actions">
        <button type="button" wire:click="toggle('saved')" data-action="saved" aria-pressed="{{ $state?->saved ? 'true' : 'false' }}">{{ $state?->saved ? 'Saved' : 'Save' }}</button>
        <button type="button" wire:click="toggle('favorite')" data-action="favorite" aria-pressed="{{ $state?->favorite ? 'true' : 'false' }}">{{ $state?->favorite ? 'Favorited' : 'Favorite' }}</button>
        <button type="button" wire:click="toggle('applied')" data-action="applied" aria-pressed="{{ $state?->applied_at ? 'true' : 'false' }}">{{ $state?->applied_at ? 'Applied (undo)' : 'Mark as applied' }}</button>
    </p>
    <p class="muted">Applying happens on the source site. Marking a job as applied only records it for you here.</p>
    <section class="card description" data-testid="description">{!! \App\Services\Jobs\HtmlSanitizer::clean($job->description) !!}</section>
</div>
