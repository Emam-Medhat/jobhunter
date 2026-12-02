<div>
    <h1>Companies</h1>
    <p class="muted">Companies behind the jobs on this site, plus companies discovered from Wikidata and GLEIF (both CC0) whether or not they are hiring; every discovered company shows its source. A company is only enriched when its name matches exactly, and shared names wait for admin review.</p>
    <p data-testid="company-tabs">
        <button type="button" wire:click="$set('view', 'hiring')" class="{{ $view === 'hiring' ? '' : 'muted' }}" data-testid="tab-hiring">Currently hiring</button>
        <button type="button" wire:click="$set('view', 'all')" class="{{ $view === 'all' ? '' : 'muted' }}" data-testid="tab-all">All companies</button>
    </p>
    <form wire:submit.prevent style="margin-bottom:12px">
        <input type="search" wire:model.live.debounce.400ms="q" placeholder="Search companies" aria-label="Search companies" style="max-width:340px">
    </form>
    <div data-testid="company-list">
        @forelse($rows as $c)
            <article class="card" style="margin-bottom:10px">
                <h3 style="margin:0"><a href="{{ route('companies.show', $c) }}">{{ $c->name }}</a> <span class="badge">{{ $c->jobs_count }} {{ \Illuminate\Support\Str::plural('job', $c->jobs_count) }}</span>@if($c->jobs_count === 0) <span class="badge">not currently hiring</span>@endif</h3>
                <p class="muted" style="margin:4px 0 0">
                    {{ $c->country ?: 'Country unknown' }}@if($c->city), {{ $c->city }}@endif
                    @if($c->industry) · {{ $c->industry }}@endif
                    @if($c->website) · <a href="{{ $c->website }}" target="_blank" rel="noopener noreferrer nofollow">Website</a>@endif
                    @if($c->wikidata_qid) · <span class="badge">Wikidata</span>@endif
                    @if($c->lei) · <span class="badge">GLEIF</span>@endif
                    @if($c->discovery_source) · <span class="badge">discovered via {{ $c->discovery_source === 'wikidata' ? 'Wikidata' : 'GLEIF' }}</span>@endif
                </p>
            </article>
        @empty
            <p class="muted">No companies found.</p>
        @endforelse
    </div>
</div>
