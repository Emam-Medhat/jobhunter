<div>
    <p><a href="{{ route('companies') }}">&larr; All companies</a></p>
    <h1>{{ $company->name }}</h1>
    <p><button type="button" wire:click="toggleWatch" aria-pressed="{{ $watching ? 'true' : 'false' }}" data-testid="watch-toggle">{{ $watching ? __('Watching') : __('Watch this company') }}</button> <span class="muted">{{ __('Daily alert when new jobs appear here.') }}</span></p>
    @if($message)<p role="status" class="notice" data-testid="company-message">{{ $message }}</p>@endif

    <section class="card" data-testid="company-profile">
        <h2>Profile</h2>
        <dl style="display:grid;grid-template-columns:max-content 1fr;gap:4px 16px">
            @if($company->legal_name)<dt class="muted">Legal name</dt><dd>{{ $company->legal_name }}</dd>@endif
            @if($company->country)<dt class="muted">Country</dt><dd>{{ $company->country }}</dd>@endif
            @if($company->city)<dt class="muted">City</dt><dd>{{ $company->city }}</dd>@endif
            @if($company->industry)<dt class="muted">Industry</dt><dd>{{ $company->industry }}</dd>@endif
            @if($company->employee_count)<dt class="muted">Employees</dt><dd>{{ number_format($company->employee_count) }}</dd>@endif
            @if($company->founded_year)<dt class="muted">Founded</dt><dd>{{ $company->founded_year }}</dd>@endif
            @if($company->entity_status)<dt class="muted">Registration status</dt><dd>{{ $company->entity_status }}</dd>@endif
            @if($company->website)<dt class="muted">Website</dt><dd><a href="{{ $company->website }}" target="_blank" rel="noopener noreferrer nofollow">{{ $company->website }}</a></dd>@endif
            @if($company->careers_url)<dt class="muted">Careers</dt><dd><a href="{{ $company->careers_url }}" target="_blank" rel="noopener noreferrer nofollow">{{ $company->careers_url }}</a></dd>@endif
            @if($company->last_verified_at)<dt class="muted">Last verified</dt><dd>{{ $company->last_verified_at->toDayDateTimeString() }}</dd>@endif
            @if($company->description)<dt class="muted">About</dt><dd>{{ $company->description }}</dd>@endif
        </dl>
        @if(!$company->wikidata_qid && !$company->lei && !$company->country && !$company->website)
            <p class="muted">No profile data yet. Profiles are filled from Wikidata and GLEIF only when the name matches exactly.</p>
        @endif
        <p class="muted">
            Sources:
            @if($company->wikidata_qid)<a href="https://www.wikidata.org/wiki/{{ $company->wikidata_qid }}" target="_blank" rel="noopener noreferrer">Wikidata {{ $company->wikidata_qid }}</a> (CC0), checked {{ $company->wikidata_enriched_at?->toDayDateTimeString() }}@else Wikidata: not checked @endif
            ·
            @if($company->lei)<a href="https://search.gleif.org/#/record/{{ $company->lei }}" target="_blank" rel="noopener noreferrer">GLEIF LEI {{ $company->lei }}</a> (CC0), checked {{ $company->gleif_enriched_at?->toDayDateTimeString() }}@else GLEIF: not checked @endif
            @if($company->ch_number) · <a href="https://find-and-update.company-information.service.gov.uk/company/{{ $company->ch_number }}" target="_blank" rel="noopener noreferrer">Companies House {{ $company->ch_number }}</a>@endif
            @if($company->sec_cik) · <a href="https://www.sec.gov/cgi-bin/browse-edgar?action=getcompany&CIK={{ $company->sec_cik }}" target="_blank" rel="noopener noreferrer">SEC EDGAR CIK {{ $company->sec_cik }}</a>@endif
            @if($company->fr_siren) · <a href="https://annuaire-entreprises.data.gouv.fr/entreprise/{{ $company->fr_siren }}" target="_blank" rel="noopener noreferrer">SIREN {{ $company->fr_siren }}</a>@endif
            @if($company->no_orgnr) · <a href="https://virksomhet.brreg.no/nb/oppslag/enheter/{{ $company->no_orgnr }}" target="_blank" rel="noopener noreferrer">Brønnøysund {{ $company->no_orgnr }}</a>@endif
            @if($company->fi_ytunnus) · <a href="https://tietopalvelu.ytj.fi/yritys/{{ $company->fi_ytunnus }}" target="_blank" rel="noopener noreferrer">YTJ {{ $company->fi_ytunnus }}</a> (CC BY 4.0)@endif
        </p>
        <p class="muted" data-testid="company-honesty">This profile is compiled from the sources above and is not guaranteed complete or current; the registry pages linked are the authoritative record.</p>
        @if($isAdmin)
            <p data-testid="admin-lookup">
                <button type="button" wire:click="lookup('wikidata')" data-testid="lookup-wikidata">Look up in Wikidata</button>
                <button type="button" wire:click="lookup('gleif')" data-testid="lookup-gleif">Look up in GLEIF</button>
                <span class="muted">Makes one real request to the chosen public API.</span>
            </p>
            <p data-testid="admin-registry-import">
                <input type="text" wire:model="registryId" placeholder="CIK / ticker / CH number" aria-label="Registry identifier" style="max-width:200px">
                <button type="button" wire:click="importRegistry('sec_edgar')" data-testid="import-edgar">Import from SEC EDGAR</button>
                <button type="button" wire:click="importRegistry('companies_house')" data-testid="import-ch">Import from Companies House</button>
                <button type="button" wire:click="importRegistry('fr_annuaire')" data-testid="import-fr">Import from France (SIREN)</button>
                <button type="button" wire:click="importRegistry('no_brreg')" data-testid="import-no">Import from Norway (org.nr)</button>
                <button type="button" wire:click="importRegistry('fi_prh')" data-testid="import-fi">Import from Finland (YTJ)</button>
                <span class="muted">One real request; uncertain matches go to the review queue, never auto-merged.</span>
            </p>
        @endif
    </section>

    <section data-testid="company-jobs">
        <h2>Open jobs at {{ $company->name }} ({{ $jobs->count() }})</h2>
        @forelse($jobs as $j)
            <article class="card" style="margin-bottom:10px">
                <h3 style="margin:0"><a href="{{ route('jobs.show', $j) }}">{{ $j->title }}</a></h3>
                <p class="muted" style="margin:4px 0 0">{{ $j->location ?: 'Location not stated' }} · {{ ucfirst($j->workplace_type ?? 'onsite') }}@if($j->published_at) · posted {{ $j->published_at->diffForHumans() }}@endif</p>
            </article>
        @empty
            <p class="muted">No open jobs from this company right now.</p>
        @endforelse
    </section>
</div>
