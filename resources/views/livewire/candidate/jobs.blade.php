<div>
    <div class="top-search">
        <span class="search-icon"><x-icon name="search"/></span>
        <input type="search" id="jobs-quick-search" wire:model.live.debounce.400ms="q" placeholder="{{ __('Search jobs, companies, or skills...') }}" aria-label="{{ __('Search jobs') }}">
        <span class="kbd">{{ __('Ctrl + K') }}</span>
    </div>
    <script>
        document.addEventListener('keydown', function (e) {
            if ((e.ctrlKey || e.metaKey) && String(e.key).toLowerCase() === 'k') {
                var el = document.getElementById('jobs-quick-search');
                if (el) { e.preventDefault(); el.focus(); el.select(); }
            }
        });
    </script>
    <section class="hero" data-testid="jobs-hero">
        <div class="hero-copy">
            <h1>{{ __('Jobs') }}</h1>
            <p class="muted">{{ __('Real openings from public sources. Every listing links to the original posting, and the platform never applies for you.') }}</p>
        </div>
        <div class="hero-art">@include('partials.hero-jobs')</div>
    </section>
    @include('partials.snapshot-notice')
    @if($privateNotice)<p class="notice" data-testid="private-profile-notice">{{ __('This employer will only see a candidate number, because your profile is private.') }} <a href="{{ route('profile') }}">{{ __('Make my profile public') }}</a></p>@endif
    @if($stats)
        <div class="stats" data-testid="jobs-stats">
            @foreach($stats as $s)
                <div class="stat-card" data-testid="stat-{{ $s['key'] }}">
                    <span class="stat-icon"><x-icon :name="$s['icon']"/></span>
                    <div class="stat-body"><span class="stat-value">{{ number_format($s['value']) }}</span><span class="stat-label">{{ $s['label'] }}</span></div>
                </div>
            @endforeach
        </div>
    @endif
    @if($catalogueEmpty)
        <div class="card" data-testid="empty-catalogue">
            <h2>{{ __('No jobs in the catalogue yet') }}</h2>
            <p class="muted">{{ __('This install has not imported anything. Jobs are only stored after a real fetch from a public source, so a fresh database starts empty: no sample rows, no placeholder listings.') }}</p>
            @if($isStaff)
                <p>{{ __('Run the first import on the server. It uses the sources that need no key (Remote OK, Remotive, and the approved Greenhouse and Lever boards):') }}</p>
                <pre><code>{{ __('php artisan jobs:first-import') }}</code></pre>
                <p class="muted">{{ __('Then reload this page. Setup steps, the full source list and which ones need a key are in') }} <code>{{ __('INSTALL.md') }}</code>{{ __('. Per-source state is on') }} <a href="{{ route('admin.sources') }}">{{ __('Job sources') }}</a>.</p>
                <form wire:submit="runFirstImport" class="import-form">
                    <button type="submit" data-testid="run-import">{{ __('Run import') }}</button>
                    <small class="muted">{{ __('Fetches Remote OK and Remotive now. The company boards run from the terminal.') }}</small>
                </form>
            @else
                <p class="muted">{{ __('An administrator still has to run the first import before jobs appear here.') }}</p>
            @endif
        </div>
    @else
    @if($importMessage)<p role="status" class="notice" data-testid="import-message">{{ $importMessage }}</p>@endif
    <section class="card u-mb-12" data-testid="new-since-visit">
        @if($visit['since'] === null)
            <p class="muted u-m-0" data-testid="new-since-first">{{ __('This is your first visit here. From your next visit, jobs that arrive in between are counted here.') }}</p>
        @elseif($visit['count'] > 0)
            <p class="u-m-0"><strong data-testid="new-since-count">{{ trans_choice(':count new job since your last visit|:count new jobs since your last visit', $visit['count'], ['count' => number_format($visit['count'])]) }}</strong> <span class="muted">({{ __('first seen after') }} <bdi dir="ltr">{{ $visit['since'] }}</bdi>)</span></p>
        @else
            <p class="muted u-m-0" data-testid="new-since-empty">{{ __('Nothing new since your last visit on :when.', ['when' => $visit['since']]) }}</p>
        @endif
    </section>
    <nav class="tabs" aria-label="{{ __('Job lists') }}">
        @foreach(['all' => __('All jobs'), 'saved' => __('Saved'), 'favorites' => __('Favorites'), 'applied' => __('Applied')] as $k => $label)
            <button type="button" wire:click="$set('view', '{{ $k }}')" data-view="{{ $k }}" @class(['tab', 'active' => $view === $k])>{{ $label }}</button>
        @endforeach
    </nav>
    <form class="filters" wire:submit.prevent>
        <input type="search" wire:model.live.debounce.400ms="q" placeholder="{{ __('Search title or company') }}" aria-label="{{ __('Search jobs') }}">
        <select wire:model.live="country" aria-label="{{ __('Country') }}"><option value="">{{ __('Any country') }}</option>@foreach($options['countries'] as $o)<option>{{ $o }}</option>@endforeach</select>
        <select wire:model.live="city" aria-label="{{ __('City') }}"><option value="">{{ __('Any city') }}</option>@foreach($options['cities'] as $o)<option>{{ $o }}</option>@endforeach</select>
        <label class="inline"><input type="checkbox" wire:model.live="gulf_only" aria-label="{!! __('Gulf & Egypt Only') !!}" data-testid="gulf-only"> {!! __('Gulf & Egypt Only') !!}</label>
        <label class="inline"><input type="checkbox" wire:model.live="remote" aria-label="{{ __('Remote only') }}"> {{ __('Remote only') }}</label>
        <select wire:model.live="employment_type" aria-label="{{ __('Job type') }}"><option value="">{{ __('Any job type') }}</option>@foreach($options['employment_types'] as $o)<option value="{{ $o }}">{{ \App\Support\Labels::label('employment', $o) }}</option>@endforeach</select>
        <select wire:model.live="experience_level" aria-label="{{ __('Experience level') }}"><option value="">{{ __('Any level') }}</option>@foreach($options['experience_levels'] as $o)<option value="{{ $o }}">{{ \App\Support\Labels::label('experience', $o) }}</option>@endforeach</select>
        <input type="number" min="0" step="1000" wire:model.live.debounce.500ms="salary_min" placeholder="{{ __('Min salary') }}" aria-label="{{ __('Minimum salary') }}">
        <input type="text" wire:model.live.debounce.500ms="company" placeholder="{{ __('Company') }}" aria-label="{{ __('Company') }}">
        <select wire:model.live="source" aria-label="{{ __('Source') }}"><option value="">{{ __('Any source') }}</option>@foreach($options['sources'] as $o)<option value="{{ $o->id }}">{{ $o->name }}</option>@endforeach</select>
        <select wire:model.live="sort" aria-label="{{ __('Sort by') }}">
            <option value="newest">{{ __('Newest') }}</option><option value="oldest">{{ __('Oldest') }}</option><option value="salary_high">{{ __('Highest salary') }}</option><option value="company">{{ __('Company A-Z') }}</option><option value="relevance">{{ __('Relevance') }}</option>
        </select>
        <button type="button" wire:click="resetFilters">{{ __('Reset') }}</button>
    </form>
    <form wire:submit="saveSearch" class="filters" data-testid="save-search-form" aria-label="{{ __('Save this search') }}">
        <label>{{ __('Save this search') }}
            <input type="text" wire:model="saveName" data-testid="save-search-name" placeholder="{{ __('Search name') }}" maxlength="80">
        </label>
        <label>{{ __('Alert frequency') }}
            <select wire:model="saveFrequency" data-testid="save-search-frequency">
                <option value="off">{{ __('Off') }}</option>
                <option value="daily">{{ __('Daily') }}</option>
                <option value="weekly">{{ __('Weekly') }}</option>
            </select>
        </label>
        <button type="submit" data-testid="save-search-submit">{{ __('Save search') }}</button>
        @if($saveMessage)<p role="status" class="muted u-self-center" data-testid="save-search-message">{{ $saveMessage }}</p>@endif
        @error('saveName')<p role="alert" class="muted u-self-center">{{ $message }}</p>@enderror
    </form>

    <p class="muted" data-testid="result-count">{{ trans_choice(':count job|:count jobs', $jobs->total(), ['count' => $jobs->total()]) }}</p>
    <p class="muted"><small>{!! __('Country, city and level are inferred from the posting text when the source does not provide them. Salary filters only match jobs that state a salary. "Gulf & Egypt Only" keeps jobs whose location is in one of the seven countries. Combined with Remote only, it shows only jobs whose description explicitly says candidates in those countries may do the remote work. A remote label such as "Remote - UAE" alone is not enough. The sources have no eligibility field, so this is read from the text and is not confirmed by the employer: always check the original posting.') !!}</small></p>
    @if($jobs->count())<div class="job-grid">@endif
    @forelse($jobs as $job)
        @php($st = $states[$job->id] ?? null)
        <article class="card" wire:key="job-{{ $job->id }}" data-job="{{ $job->id }}">
            <h3><a href="{{ route('jobs.show', $job) }}">{{ $job->title }}</a></h3>
            <p class="job-company">{{ $job->company_name }}</p>
            <div class="job-meta">
                @if($job->location)<span class="chip">{{ $job->location }}</span>@endif
                @if($job->workplace_type)<span class="badge">{{ \App\Support\Labels::label('workplace', $job->workplace_type) }}</span>@endif
                @if($job->salary_max)<span class="chip">{{ $job->salary_currency }} {{ number_format($job->salary_min ?? 0) }}&ndash;{{ number_format($job->salary_max) }}</span>@endif
            </div>
            <p class="muted">
                @foreach($job->records as $r)
                    <span class="attribution">{{ $r->source->attribution_text ?: __('Source:').' '.$r->source->name }}
                        &mdash; <a href="{{ $r->original_url }}" target="_blank" rel="noopener noreferrer nofollow">{{ __('View original posting') }}</a></span>@if(! $loop->last)<br>@endif
                @endforeach
            </p>
            <p class="actions">
                <button type="button" wire:click="toggle({{ $job->id }}, 'saved')" data-action="saved" aria-pressed="{{ $st?->saved ? 'true' : 'false' }}">{{ $st?->saved ? __('Saved') : __('Save') }}</button>
                <button type="button" wire:click="toggle({{ $job->id }}, 'favorite')" data-action="favorite" aria-pressed="{{ $st?->favorite ? 'true' : 'false' }}">{{ $st?->favorite ? __('Favorited') : __('Favorite') }}</button>
                <button type="button" wire:click="toggle({{ $job->id }}, 'applied')" data-action="applied" aria-pressed="{{ $st?->applied_at ? 'true' : 'false' }}">{{ $st?->applied_at ? __('Applied (undo)') : __('Mark as applied') }}</button>
            </p>
            <x-applied-audience :job="$job" :applied="(bool) $st?->applied_at" />
        </article>
    @empty
        <p class="muted">No active jobs match.</p>
    @endforelse
    @if($jobs->count())</div>@endif
    {{ $jobs->links() }}
    @endif
</div>
