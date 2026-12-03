<div>
    <h1>Companies</h1>
    <p class="muted" data-testid="coverage-note">This directory is compiled from the sources shown below and is not complete: it covers companies behind jobs on this site plus companies discovered or imported from the named public sources, whether or not they are hiring. A company is only enriched or imported on an exact or reviewed match; uncertain matches wait in the admin review queue.</p>
    <p class="muted" data-testid="coverage-counts">{{ $companyTotal }} {{ \Illuminate\Support\Str::plural('company', $companyTotal) }} total
        @foreach($sourceCounts as $k => $n) · {{ $n }} via {{ ['wikidata' => 'Wikidata', 'gleif' => 'GLEIF', 'companies_house' => 'Companies House', 'sec_edgar' => 'SEC EDGAR', 'fr_annuaire' => 'annuaire-entreprises', 'no_brreg' => 'Brønnøysund', 'fi_prh' => 'YTJ/PRH', 'job_ingest' => 'job sources'][$k] ?? $k }}@endforeach
    </p>
    <p data-testid="company-tabs">
        <button type="button" wire:click="$set('view', 'hiring')" class="{{ $view === 'hiring' ? '' : 'muted' }}" data-testid="tab-hiring">Currently hiring</button>
        <button type="button" wire:click="$set('view', 'all')" class="{{ $view === 'all' ? '' : 'muted' }}" data-testid="tab-all">All companies</button>
        <button type="button" wire:click="$set('view', 'watching')" class="{{ $view === 'watching' ? '' : 'muted' }}" data-testid="tab-watching">Watching</button>
    </p>
    <form wire:submit.prevent style="margin-bottom:12px; display:flex; gap:8px; flex-wrap:wrap">
        <input type="search" wire:model.live.debounce.400ms="q" placeholder="Search companies" aria-label="Search companies" style="max-width:220px">
        <select wire:model.live="country" aria-label="Filter by country" data-testid="filter-country">
            <option value="">All countries</option>
            @foreach($countries as $co)<option value="{{ $co }}">{{ $co }}</option>@endforeach
        </select>
        <input type="search" wire:model.live.debounce.400ms="city" placeholder="City" aria-label="Filter by city" style="max-width:140px">
        <input type="search" wire:model.live.debounce.400ms="industry" placeholder="Sector" aria-label="Filter by sector" style="max-width:160px">
        <select wire:model.live="size" aria-label="Filter by company size" data-testid="filter-size">
            <option value="">Any size</option>
            @foreach(\App\Livewire\Candidate\Companies::SIZE_BUCKETS as $b => $range)<option value="{{ $b }}">{{ $b }} employees</option>@endforeach
        </select>
    </form>
    <div data-testid="company-list">
        @forelse($rows as $c)
            <article class="card" style="margin-bottom:10px">
                <h3 style="margin:0"><a href="{{ route('companies.show', $c) }}">{{ $c->name }}</a> <span class="badge">{{ $c->jobs_count }} {{ \Illuminate\Support\Str::plural('job', $c->jobs_count) }}</span>@if($c->jobs_count === 0) <span class="badge">not currently hiring</span>@endif</h3>
                <p class="muted" style="margin:4px 0 0">
                    {{ $c->country ?: 'Country unknown' }}@if($c->city), {{ $c->city }}@endif
                    @if($c->industry) · {{ $c->industry }}@endif
                    @if($c->employee_count) · ~{{ number_format($c->employee_count) }} employees @endif
                    @if($c->website) · <a href="{{ $c->website }}" target="_blank" rel="noopener noreferrer nofollow">Website</a>@endif
                    @if($c->careers_url) · <a href="{{ $c->careers_url }}" target="_blank" rel="noopener noreferrer nofollow">Careers</a>@endif
                    @if($c->wikidata_qid) · <span class="badge">Wikidata</span>@endif
                    @if($c->lei) · <span class="badge">GLEIF</span>@endif
                    @if($c->ch_number) · <span class="badge">Companies House</span>@endif
                    @if($c->sec_cik) · <span class="badge">SEC EDGAR</span>@endif
                    @if($c->discovery_source) · <span class="badge">discovered via {{ ['wikidata' => 'Wikidata', 'gleif' => 'GLEIF', 'companies_house' => 'Companies House', 'sec_edgar' => 'SEC EDGAR'][$c->discovery_source] ?? $c->discovery_source }}</span>@endif
                </p>
            </article>
        @empty
            <p class="muted">No companies found.</p>
        @endforelse
    </div>
</div>
