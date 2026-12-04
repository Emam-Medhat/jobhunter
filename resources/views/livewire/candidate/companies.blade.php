<div class="co-page">
    <header class="page-head">
        <div>
            <h1>{{ __('Companies') }}</h1>
            <p class="muted">{{ __('Who is hiring on this site, and who we know about.') }}</p>
        </div>
    </header>

    <p class="muted coverage" data-testid="coverage-note">{{ __('This directory is compiled from the sources shown below and is not complete: it covers companies behind jobs on this site plus companies discovered or imported from the named public sources, whether or not they are hiring. A company is only enriched or imported on an exact or reviewed match; uncertain matches wait in the admin review queue.') }}</p>
    <p class="muted coverage-counts" data-testid="coverage-counts">{{ trans_choice(':count company total|:count companies total', $companyTotal, ['count' => $companyTotal]) }}
        @foreach($sourceCounts as $k => $n) &middot; {{ $n }} {{ __('via') }} {{ ['wikidata' => 'Wikidata', 'gleif' => 'GLEIF', 'companies_house' => 'Companies House', 'sec_edgar' => 'SEC EDGAR', 'fr_annuaire' => 'annuaire-entreprises', 'no_brreg' => 'Brønnøysund', 'fi_prh' => 'YTJ/PRH', 'job_ingest' => __('job sources')][$k] ?? $k }}@endforeach
    </p>

    <div class="co-toolbar">
        <div class="segmented" data-testid="company-tabs" role="tablist">
            <button type="button" role="tab" wire:click="$set('view', 'hiring')" @class(['active' => $view === 'hiring']) aria-selected="{{ $view === 'hiring' ? 'true' : 'false' }}" data-testid="tab-hiring">{{ __('Currently hiring') }}</button>
            <button type="button" role="tab" wire:click="$set('view', 'all')" @class(['active' => $view === 'all']) aria-selected="{{ $view === 'all' ? 'true' : 'false' }}" data-testid="tab-all">{{ __('All companies') }}</button>
            <button type="button" role="tab" wire:click="$set('view', 'watching')" @class(['active' => $view === 'watching']) aria-selected="{{ $view === 'watching' ? 'true' : 'false' }}" data-testid="tab-watching">{{ __('Watching') }}</button>
        </div>
    </div>

    <form class="co-filters" wire:submit.prevent>
        <label class="field"><span>{{ __('Search') }}</span>
            <input type="search" wire:model.live.debounce.400ms="q" placeholder="{{ __('Company name') }}" aria-label="{{ __('Search companies') }}"></label>
        <label class="field"><span>{{ __('Country') }}</span>
            <select wire:model.live="country" aria-label="{{ __('Filter by country') }}" data-testid="filter-country">
                <option value="">{{ __('All countries') }}</option>
                @foreach($countries as $co)<option value="{{ $co }}">{{ $co }}</option>@endforeach
            </select></label>
        <label class="field"><span>{{ __('City') }}</span>
            <input type="search" wire:model.live.debounce.400ms="city" placeholder="{{ __('Any city') }}" aria-label="{{ __('Filter by city') }}"></label>
        <label class="field"><span>{{ __('Sector') }}</span>
            <input type="search" wire:model.live.debounce.400ms="industry" placeholder="{{ __('Any sector') }}" aria-label="{{ __('Filter by sector') }}"></label>
        <label class="field"><span>{{ __('Size') }}</span>
            <select wire:model.live="size" aria-label="{{ __('Filter by company size') }}" data-testid="filter-size">
                <option value="">{{ __('Any size') }}</option>
                @foreach(\App\Livewire\Candidate\Companies::SIZE_BUCKETS as $b => $range)<option value="{{ $b }}">{{ $b }} {{ __('employees') }}</option>@endforeach
            </select></label>
    </form>

    <p class="muted co-result-count">{{ trans_choice(':count company|:count companies', $rows->count(), ['count' => $rows->count()]) }}</p>

    <div class="co-grid" data-testid="company-list">
        @forelse($rows as $c)
            <article class="co-card">
                <div class="co-card-head">
                    @if($c->logo_path)<img class="co-logo" src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($c->logo_path) }}" alt="" width="44" height="44">@else<span class="co-logo" aria-hidden="true">{{ mb_strtoupper(mb_substr($c->name, 0, 1)) }}</span>@endif
                    <div class="co-card-title">
                        <h3><a href="{{ route('companies.show', $c) }}">{{ $c->name }}</a></h3>
                        <span class="muted">{{ $c->country ?: __('Country unknown') }}@if($c->city), {{ $c->city }}@endif</span>
                        @if($c->tagline)<span class="co-tagline">{{ $c->tagline }}</span>@endif
                    </div>
                    @if($c->jobs_count > 0)
                        <span class="badge ok">{{ trans_choice(':count job|:count jobs', $c->jobs_count, ['count' => $c->jobs_count]) }}</span>
                    @else
                        <span class="badge">{{ __('not currently hiring') }}</span>
                    @endif
                </div>
                <div class="co-meta">
                    @if($c->industry)<span class="chip">{{ $c->industry }}</span>@endif
                    @if($c->employee_count)<span class="chip">~{{ number_format($c->employee_count) }} {{ __('employees') }}</span>@endif
                    @if($c->wikidata_qid)<span class="chip" title="{{ __('Wikidata') }}">{{ __('Wikidata') }}</span>@endif
                    @if($c->lei)<span class="chip" title="{{ __('GLEIF') }}">{{ __('GLEIF') }}</span>@endif
                    @if($c->ch_number)<span class="chip" title="{{ __('Companies House') }}">{{ __('Companies House') }}</span>@endif
                    @if($c->sec_cik)<span class="chip" title="{{ __('SEC EDGAR') }}">{{ __('SEC EDGAR') }}</span>@endif
                    @if($c->discovery_source)<span class="chip">{{ __('discovered via :source', ['source' => ['wikidata' => 'Wikidata', 'gleif' => 'GLEIF', 'companies_house' => 'Companies House', 'sec_edgar' => 'SEC EDGAR'][$c->discovery_source] ?? $c->discovery_source]) }}</span>@endif
                </div>
                <div class="co-links">
                    <a href="{{ route('companies.show', $c) }}">{{ __('Open company') }} <span class="arrow" aria-hidden="true">&rarr;</span></a>
                    @if($c->website)<a href="{{ $c->website }}" target="_blank" rel="noopener noreferrer nofollow">{{ __('Website') }}</a>@endif
                    @if($c->careers_url)<a href="{{ $c->careers_url }}" target="_blank" rel="noopener noreferrer nofollow">{{ __('Careers') }}</a>@endif
                </div>
            </article>
        @empty
            <p class="muted">{{ __('No companies found.') }}</p>
        @endforelse
    </div>
</div>
