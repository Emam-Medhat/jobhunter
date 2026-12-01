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
        <dt>Salary</dt><dd>{{ $job->salary_max ? $job->salary_currency.' '.number_format($job->salary_min ?? 0).' to '.number_format($job->salary_max).' (as stated by the source)' : 'Not stated' }}</dd>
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
    <p><a href="{{ route('jobs.tailor', $job) }}" data-testid="tailor-for-job">Tailor my CV for this job</a></p>
    <p class="actions">
        <button type="button" wire:click="toggle('saved')" data-action="saved" aria-pressed="{{ $state?->saved ? 'true' : 'false' }}">{{ $state?->saved ? 'Saved' : 'Save' }}</button>
        <button type="button" wire:click="toggle('favorite')" data-action="favorite" aria-pressed="{{ $state?->favorite ? 'true' : 'false' }}">{{ $state?->favorite ? 'Favorited' : 'Favorite' }}</button>
        <button type="button" wire:click="toggle('applied')" data-action="applied" aria-pressed="{{ $state?->applied_at ? 'true' : 'false' }}">{{ $state?->applied_at ? 'Applied (undo)' : 'Mark as applied' }}</button>
    </p>
    <p class="muted">Applying happens on the source site. Marking a job as applied only records it for you here.</p>
    <section class="card description" data-testid="description">{!! \App\Services\Jobs\HtmlSanitizer::clean($job->description) !!}</section>
</div>
