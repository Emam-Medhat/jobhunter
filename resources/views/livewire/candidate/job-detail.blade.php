<div class="job-detail">
    <p class="crumb"><a href="{{ route('jobs') }}">{{ __('← Back to jobs') }}</a></p>

    @if($job->status !== 'active')<p class="notice" data-testid="expired-note">{{ __('This job is no longer listed by its sources (') }}{{ \App\Support\Labels::label('job', $job->status) }}{{ __('). Check the original posting before applying.') }}</p>@endif

    <section class="job-head card">
        <div class="job-head-main">
            <h1>{{ $job->title }}</h1>
            <p class="job-company">{{ $job->company_name }}@if($job->location) <span class="muted">&middot; {{ $job->location }}</span>@endif</p>
            <div class="job-meta">
                @if($job->workplace_type)<span class="badge">{{ \App\Support\Labels::label('workplace', $job->workplace_type) }}</span>@endif
                @if($job->employment_type)<span class="chip">{{ \App\Support\Labels::label('employment', $job->employment_type) }}</span>@endif
                @if($job->experience_level)<span class="chip">{{ \App\Support\Labels::label('experience', $job->experience_level) }}</span>@endif
                @if($job->salary_max)<span class="chip">{{ $job->salary_currency }} {{ number_format($job->salary_min ?? 0) }}&ndash;{{ number_format($job->salary_max) }}</span>@endif
                @if($match)<span class="badge" data-testid="match-score">{{ __('Match') }} {{ $match->score ?? '—' }}</span>@endif
            </div>
            <div class="job-head-actions">
                @php($first = $records->first())
                @if($first)
                    <a class="btn" href="{{ $first->original_url }}" target="_blank" rel="noopener noreferrer nofollow" data-testid="apply-original">{{ __('View original posting') }}</a>
                @endif
                <button type="button" wire:click="toggle('saved')" data-action="saved" aria-pressed="{{ $state?->saved ? 'true' : 'false' }}">{{ $state?->saved ? __('Saved') : __('Save') }}</button>
                <button type="button" wire:click="toggle('favorite')" data-action="favorite" aria-pressed="{{ $state?->favorite ? 'true' : 'false' }}">{{ $state?->favorite ? 'Favorited' : 'Favorite' }}</button>
                <button type="button" wire:click="toggle('applied')" data-action="applied" aria-pressed="{{ $state?->applied_at ? 'true' : 'false' }}">{{ $state?->applied_at ? 'Applied (undo)' : 'Mark as applied' }}</button>
                <button type="button" wire:click="track" data-testid="track-app">{{ __('Track in my applications') }}</button>
            </div>
            <x-applied-audience :job="$job" :applied="(bool) $state?->applied_at" />
            @if($privateNotice)<p class="notice" data-testid="private-profile-notice">{{ __('This employer will only see a candidate number, because your profile is private.') }} <a href="{{ route('profile') }}">{{ __('Make my profile public') }}</a></p>@endif
            @if($trackMessage)<p class="notice" data-testid="track-message">{{ $trackMessage }} <a href="{{ route('applications') }}">{{ __('Open') }}</a></p>@endif
            <p class="muted"><small>Applying happens on the source site. Nothing is submitted for you, and marking it applied only records it here.</small></p>
        </div>
    </section>

    <div class="job-body">
        <div class="job-main">
            @if($match)
            <section class="card" data-testid="job-match-criteria">
                <h2>{{ __('How this job matches you') }} <span class="badge">{{ $match->score }}%</span></h2>
                <x-match-criteria :match="$match"/>
                <p class="small"><a href="{{ route('matches.tune') }}">{{ __('Tune your matching') }}</a></p>
            </section>
            @endif
            <section class="card description" data-testid="description">
                <h2>{{ __('About this role') }}</h2>
                <div class="prose">{!! \App\Services\Jobs\HtmlSanitizer::clean($job->description) !!}</div>
            </section>

            <section class="card" data-testid="sources">
                <h2>{{ __('Where this job was found') }}</h2>
                @foreach($records as $r)
                    <p data-source-record="{{ $r->id }}"><strong>{{ $r->source->attribution_text ?: 'Source: '.$r->source->name }}</strong><br>
                        First seen {{ $r->first_seen_at->toFormattedDateString() }}, last seen {{ $r->last_seen_at->toFormattedDateString() }}.
                        <a href="{{ $r->original_url }}" target="_blank" rel="noopener noreferrer nofollow">View original posting</a></p>
                @endforeach
                @if($records->count() > 1)<p class="muted">Listed by {{ $records->count() }} sources and shown once.</p>@endif
            </section>

            @if($similar->count())
                <section class="card" data-testid="similar-jobs">
                    <h2>{{ __('More at this company') }}</h2>
                    <div class="similar">
                        @foreach($similar as $s)
                            <a class="similar-item" href="{{ route('jobs.show', $s) }}">
                                <strong>{{ $s->title }}</strong>
                                <span class="muted">{{ $s->company_name }}@if($s->location) &middot; {{ $s->location }}@endif</span>
                            </a>
                        @endforeach
                    </div>
                </section>
            @endif
        </div>

        <aside class="job-aside">
            <section class="card">
                <h2>{{ __('Job facts') }}</h2>
                <dl class="facts facts-stack">
                    <dt>{{ __('Published') }}</dt><dd data-testid="published">{{ $job->published_at?->toFormattedDateString() ?? __('Not stated by the source') }}</dd>
                    <dt>{{ __('First seen here') }}</dt><dd>{{ $job->first_discovered_at?->toFormattedDateString() }}</dd>
                    <dt>{{ __('Last seen') }}</dt><dd>{{ $job->last_seen_at?->toFormattedDateString() }}</dd>
                    <dt>{{ __('Workplace') }}</dt><dd>{{ $job->workplace_type ? \App\Support\Labels::label('workplace', $job->workplace_type) : __('Not stated') }}</dd>
                    <dt>{{ __('Job type') }}</dt><dd>{{ $job->employment_type ? \App\Support\Labels::label('employment', $job->employment_type) : __('Not stated') }}</dd>
                    <dt>{{ __('Level') }}</dt><dd>{{ $job->experience_level ? __(':level (inferred from the title)', ['level' => \App\Support\Labels::label('experience', $job->experience_level)]) : __('Not stated') }}</dd>
                    <dt>{{ __('Country / city') }}</dt><dd>{{ $job->country ?? 'Unknown' }}{{ $job->city ? ' / '.$job->city : '' }}</dd>
                    <dt>{{ __('Salary') }}</dt><dd data-testid="salary">{{ $job->salary_max ? $job->salary_currency.' '.number_format($job->salary_min ?? 0).' to '.number_format($job->salary_max).($job->salary_period ? ' per '.$job->salary_period : ' (period not stated)').' (as stated by the source)' : 'Not stated' }}</dd>
                    @if($job->salary_max_usd_year)<dt>{{ __('Estimated in USD') }}</dt><dd data-testid="salary-usd">About USD {{ number_format($job->salary_min_usd_year ?? 0) }} to {{ number_format($job->salary_max_usd_year) }} per year. This is an estimate: rate {{ rtrim(rtrim((string) $job->salary_fx_rate, '0'), '.') }} from {{ $job->salary_fx_source }}, dated <bdi dir="ltr">{{ $job->salary_fx_date?->toDateString() }}</bdi>.</dd>@endif
                    @if($job->remote_eligibility)<dt>{{ __('Remote eligibility') }}</dt><dd data-testid="eligibility">{{ __(['explicit_allowed' => 'Description explicitly allows candidates in a Gulf/Egypt country', 'country_mentioned' => 'Remote label names a Gulf/Egypt country, no explicit allowance', 'location_only' => 'Gulf/Egypt place named, remote eligibility not stated', 'other_regions' => 'Restricted to or listed for other regions', 'unknown' => 'Unknown'][$job->remote_eligibility] ?? $job->remote_eligibility) }}. <small class="muted">Read from the posting text, not confirmed by the employer.@if($job->remote_eligibility_evidence) Evidence: "{{ $job->remote_eligibility_evidence }}".@endif</small></dd>@endif
                    <dt>{{ __('Completeness') }}</dt><dd data-testid="completeness">{{ $job->completeness_score ?? 'n/a' }}/100 <small class="muted">(how many expected fields the posting fills in)</small></dd>
                    <dt>{{ __('Quality') }}</dt><dd data-testid="quality">{{ $job->quality_score ?? 'n/a' }}/100 <small class="muted">(trust signals: freshness, several sources, direct apply link, stated salary, structure, no red flags)</small></dd>
                    <dt>{{ __('Last verified') }}</dt><dd data-testid="verified">{{ \App\Support\Dates::format(\Illuminate\Support\Carbon::parse($records->max('last_seen_at') ?? $job->last_seen_at)) }} <small class="muted">(when a source last listed it)</small></dd>
                </dl>
            </section>

            <section class="card">
                <h2>{{ __('Career tools') }}</h2>
                <p><a href="{{ route('jobs.tailor', $job) }}" data-testid="tailor-for-job">{{ __('Tailor my CV for this job') }}</a></p>
                <p><a href="{{ route('jobs.ai', $job) }}" data-testid="ai-tools">{{ __('AI career tools') }}</a></p>
            </section>
        </aside>
    </div>
</div>
