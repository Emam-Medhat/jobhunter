<div class="cp" data-testid="company-page">
    <p class="cp-back"><a href="{{ route('companies') }}">&larr; {{ __('All companies') }}</a></p>

    <article class="cp-card">
        <div class="cp-cover" @if($coverUrl) style="background-image:url('{{ $coverUrl }}')" @endif aria-hidden="true"></div>
        <header class="cp-head">
            @if($logoUrl)
                <img class="cp-logo" src="{{ $logoUrl }}" alt="{{ $company->name }}" width="96" height="96">
            @else
                <span class="cp-logo cp-logo-initial" aria-hidden="true">{{ mb_strtoupper(mb_substr($company->name, 0, 1)) }}</span>
            @endif
            <div class="cp-identity">
                <h1>{{ $company->name }}
                    @if($company->isVerified())<span class="badge ok" data-testid="verified-badge">{{ __('Verified') }}</span>@endif
                </h1>
                @if($company->tagline)<p class="cp-tagline" data-testid="company-tagline">{{ $company->tagline }}</p>@endif
                <p class="cp-facts" data-testid="company-facts">
                    @if($company->industry)<span>{{ $company->industry }}</span>@endif
                    @if($company->employee_count)<span>{{ number_format($company->employee_count) }} {{ __('employees') }}</span>@endif
                    @if($company->city || $company->country)<span>{{ collect([$company->city, $company->country])->filter()->implode(', ') }}</span>@endif
                    @if($company->founded_year)<span>{{ __('Founded') }} {{ $company->founded_year }}</span>@endif
                </p>
                @if($company->website)
                    <p class="cp-site"><a href="{{ $company->website }}" target="_blank" rel="noopener noreferrer nofollow">{{ $company->website }}</a></p>
                @endif
            </div>
        </header>

        <div class="cp-actions">
            <button type="button" class="btn {{ $watching ? 'secondary' : '' }}" wire:click="toggleWatch"
                    aria-pressed="{{ $watching ? 'true' : 'false' }}" data-testid="follow-toggle">
                {{ $watching ? __('Following') : __('Follow') }}
            </button>
            <span class="muted" data-testid="follower-count">{{ trans_choice(':count follower|:count followers', $followerCount, ['count' => $followerCount]) }}</span>
            @if($company->website)<a class="btn secondary" href="{{ $company->website }}" target="_blank" rel="noopener noreferrer nofollow" data-testid="visit-website">{{ __('Visit website') }}</a>@endif
            @if($company->careers_url)<a class="btn secondary" href="{{ $company->careers_url }}" target="_blank" rel="noopener noreferrer nofollow">{{ __('Careers page') }}</a>@endif
            @if($employerUser && (int) $employerUser->id !== (int) (auth()->id() ?? 0))
                <button type="button" class="btn secondary" wire:click="messageEmployer" data-testid="message-employer">{{ __('Message the employer') }}</button>
            @endif
            @if($isOwner)<a class="btn secondary" href="{{ route('employer.company') }}" data-testid="edit-company">{{ __('Edit page') }}</a>@endif
        </div>
        @if($message)<p role="status" class="notice" data-testid="company-message">{{ $message }}</p>@endif

        <nav class="cp-tabs" role="tablist" aria-label="{{ __('Company sections') }}">
            @foreach(['home' => __('Home'), 'about' => __('About'), 'posts' => __('Posts'), 'jobs' => __('Jobs'), 'people' => __('People'), 'reviews' => __('Reviews')] as $key => $label)
                <button type="button" role="tab" wire:click="setTab('{{ $key }}')"
                        @class(['active' => $tab === $key]) aria-selected="{{ $tab === $key ? 'true' : 'false' }}"
                        data-testid="tab-{{ $key }}">
                    {{ $label }}@if($key === 'jobs' && $openJobsCount) <span class="cp-count">{{ $openJobsCount }}</span>@endif @if($key === 'people' && $peopleCount) <span class="cp-count">{{ $peopleCount }}</span>@endif @if($key === 'posts' && $postCount) <span class="cp-count">{{ $postCount }}</span>@endif @if($key === 'reviews' && $reviewCount) <span class="cp-count">{{ $reviewCount }}</span>@endif
                </button>
            @endforeach
        </nav>

        <div class="cp-body">
            <div class="cp-main">
                @if($tab === 'home')
                    <section data-testid="panel-home">
                        <h2>{{ __('Overview') }}</h2>
                        @if($company->about || $company->description)
                            <p class="cp-text">{!! nl2br(e($company->about ?: $company->description)) !!}</p>
                        @else
                            <p class="muted">{{ $company->discovery_source === 'employer' ? __('No description yet. This company was added by its employer on this site.') : __('No description yet. This company is in the directory because it has jobs or a public registry record on file.') }}</p>
                        @endif
                        <div class="cp-stats" data-testid="company-stats">
                            <div><span class="cp-stat-value">{{ number_format($openJobsCount) }}</span><span class="cp-stat-label">{{ __('open jobs') }}</span></div>
                            <div><span class="cp-stat-value">{{ number_format($followerCount) }}</span><span class="cp-stat-label">{{ __('followers here') }}</span></div>
                            <div><span class="cp-stat-value">{{ number_format($peopleCount) }}</span><span class="cp-stat-label">{{ __('people list this company') }}</span></div>
                        </div>

                        <h2>{{ __('Latest openings') }}</h2>
                        @forelse($jobs as $j)
                            <article class="cp-job" wire:key="home-job-{{ $j->id }}">
                                <h3><a href="{{ route('jobs.show', $j) }}">{{ $j->title }}</a></h3>
                                <p class="muted">{{ $j->location ?: __('Location not stated') }}@if($j->published_at) &middot; {{ $j->published_at->diffForHumans() }}@endif</p>
                            </article>
                        @empty
                            <p class="muted">{{ __('No open jobs from this company right now.') }}</p>
                        @endforelse
                        @if($openJobsCount > $jobs->count())
                            <p><button type="button" class="btn secondary" wire:click="setTab('jobs')">{{ trans_choice('See all :count job|See all :count jobs', (int) $openJobsCount, ['count' => $openJobsCount]) }}</button></p>
                        @endif

                        @if($people->isNotEmpty())
                            <h2>{{ __('People you can see here') }}</h2>
                            <ul class="cp-people">
                                @foreach($people->take(4) as $person)
                                    <li>
                                        <a href="{{ route('profile.public', ['slug' => $person->profile_slug]) }}">{{ $person->candidateProfile?->full_name ?: $person->name }}</a>
                                        <span class="muted">{{ $person->candidateProfile?->headline }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </section>
                @elseif($tab === 'about')
                    <section data-testid="panel-about">
                        <h2>{{ __('About') }}</h2>
                        @if($company->about || $company->description)
                            <p class="cp-text">{!! nl2br(e($company->about ?: $company->description)) !!}</p>
                        @else
                            <p class="muted">{{ __('No description on file yet.') }}</p>
                        @endif
                        <dl class="cp-dl">
                            @if($company->legal_name)<dt>{{ __('Legal name') }}</dt><dd>{{ $company->legal_name }}</dd>@endif
                            @if($company->industry)<dt>{{ __('Industry') }}</dt><dd>{{ $company->industry }}</dd>@endif
                            @if($company->employee_count)<dt>{{ __('Company size') }}</dt><dd>{{ number_format($company->employee_count) }} {{ __('employees') }}</dd>@endif
                            @if($company->city || $company->country)<dt>{{ __('Headquarters') }}</dt><dd>{{ collect([$company->city, $company->country])->filter()->implode(', ') }}</dd>@endif
                            @if($company->founded_year)<dt>{{ __('Founded') }}</dt><dd>{{ $company->founded_year }}</dd>@endif
                            @if($company->website)<dt>{{ __('Website') }}</dt><dd><a href="{{ $company->website }}" target="_blank" rel="noopener noreferrer nofollow">{{ $company->website }}</a></dd>@endif
                            @if($company->careers_url)<dt>{{ __('Careers') }}</dt><dd><a href="{{ $company->careers_url }}" target="_blank" rel="noopener noreferrer nofollow">{{ $company->careers_url }}</a></dd>@endif
                            @if($company->entity_status)<dt>{{ __('Registration status') }}</dt><dd>{{ $company->entity_status }}</dd>@endif
                        </dl>
                        @if(!empty($company->specialties))
                            <h2>{{ __('Specialties') }}</h2>
                            <p class="cp-chips">@foreach($company->specialties as $s)<span class="chip">{{ $s }}</span>@endforeach</p>
                        @endif
                        @if($isAdmin)
                            <p data-testid="admin-lookup">
                                <button type="button" class="btn secondary" wire:click="lookup('wikidata')" data-testid="lookup-wikidata">{{ __('Look up in Wikidata') }}</button>
                                <button type="button" class="btn secondary" wire:click="lookup('gleif')" data-testid="lookup-gleif">{{ __('Look up in GLEIF') }}</button>
                                <span class="muted">{{ __('Makes one real request to the chosen public API.') }}</span>
                            </p>
                            <p data-testid="admin-registry-import">
                                <input class="u-maxw-200" type="text" wire:model="registryId" placeholder="{{ __('CIK / ticker / CH number') }}" aria-label="{{ __('Registry identifier') }}">
                                <button type="button" class="btn secondary" wire:click="importRegistry('sec_edgar')" data-testid="import-edgar">{{ __('SEC EDGAR') }}</button>
                                <button type="button" class="btn secondary" wire:click="importRegistry('companies_house')" data-testid="import-ch">{{ __('Companies House') }}</button>
                                <button type="button" class="btn secondary" wire:click="importRegistry('fr_annuaire')" data-testid="import-fr">{{ __('France (SIREN)') }}</button>
                                <button type="button" class="btn secondary" wire:click="importRegistry('no_brreg')" data-testid="import-no">{{ __('Norway (org.nr)') }}</button>
                                <button type="button" class="btn secondary" wire:click="importRegistry('fi_prh')" data-testid="import-fi">{{ __('Finland (YTJ)') }}</button>
                            </p>
                        @endif
                    </section>
                @elseif($tab === 'posts')
                    <section data-testid="panel-posts">
                        <h2>{{ __('Posts from :name', ['name' => $company->name]) }}</h2>
                        @forelse($posts as $post)
                            <article class="cp-post" wire:key="company-post-{{ $post->id }}" data-testid="company-post">
                                <p class="cp-text">{!! nl2br(e($post->body)) !!}</p>
                                @if($post->media->isNotEmpty())
                                    <div class="sf-media">
                                        @foreach($post->media as $m)
                                            @if($m->kind === 'video')
                                                <video controls preload="metadata" src="{{ $m->url() }}" data-testid="company-post-video"></video>
                                            @else
                                                <img src="{{ $m->url() }}" alt="" loading="lazy" data-testid="company-post-image">
                                            @endif
                                        @endforeach
                                    </div>
                                @endif
                                <p class="muted">{{ \App\Support\Dates::format($post->created_at) }}
                                    @if($post->user)<span> &middot; {{ __('published by') }} {{ $post->user->displayName() }}</span>@endif
                                    &middot; {{ trans_choice(':count like|:count likes', (int) $post->reactions_count, ['count' => (int) $post->reactions_count]) }}
                                    &middot; {{ trans_choice(':count comment|:count comments', (int) $post->comments_count, ['count' => (int) $post->comments_count]) }}
                                </p>
                            </article>
                        @empty
                            <p class="muted" data-testid="company-posts-empty">{{ __('This company has not posted anything yet. Posts appear here when the company owner publishes one from the employer area.') }}</p>
                        @endforelse
                    </section>
                @elseif($tab === 'jobs')
                    <section data-testid="panel-jobs">
                        <h2>{{ __('Open jobs at :name', ['name' => $company->name]) }}</h2>
                        @forelse($jobs as $j)
                            <article class="cp-job" wire:key="job-{{ $j->id }}">
                                <h3><a href="{{ route('jobs.show', $j) }}">{{ $j->title }}</a></h3>
                                <p class="muted">{{ $j->location ?: __('Location not stated') }} &middot; {{ \App\Support\Labels::label('workplace', $j->workplace_type ?? 'onsite') }}@if($j->published_at) &middot; {{ $j->published_at->diffForHumans() }}@endif</p>
                            </article>
                        @empty
                            <p class="muted">{{ __('No open jobs from this company right now.') }}</p>
                        @endforelse
                    </section>
                @elseif($tab === 'reviews')
                    <section data-testid="panel-reviews">
                        <h2>{{ __('Reviews of :name', ['name' => $company->name]) }}</h2>
                        @if($reviewCount > 0)
                            <p data-testid="review-summary">
                                <strong dir="ltr">{{ number_format($reviewAverage, 1) }} / 5</strong>
                                <span class="muted">{{ trans_choice(':count review|:count reviews', $reviewCount, ['count' => $reviewCount]) }}</span>
                            </p>
                        @endif
                        @forelse($reviews as $r)
                            <article class="card" wire:key="review-{{ $r->id }}" data-testid="review-{{ $r->id }}">
                                <strong>{{ $r->title ?: __('Review') }}</strong>
                                <span class="muted" dir="ltr">{{ $r->rating }} / 5</span>
                                <p>{!! nl2br(e($r->body)) !!}</p>
                                <p class="muted">{{ $r->user?->candidateProfile?->full_name ?: ($r->user?->name ?? __('Someone')) }} &middot; {{ $r->created_at?->format('Y-m-d') }}</p>
                            </article>
                        @empty
                            <p class="muted" data-testid="reviews-empty">{{ __('No reviews yet. Only people who track this company or have applied to one of its jobs can write one.') }}</p>
                        @endforelse

                        @if($canReview)
                            <section class="card" data-testid="review-form">
                                <h3>{{ $myReview ? __('Edit your review') : __('Write a review') }}</h3>
                                <p class="muted">{{ __('You can review this company because you follow it or applied to one of its jobs.') }}</p>
                                <div class="grid">
                                    <label>{{ __('Rating (1 to 5)') }}
                                        <input type="number" min="1" max="5" wire:model="rating" data-testid="review-rating">
                                    </label>
                                    <label>{{ __('Title') }}
                                        <input type="text" maxlength="150" wire:model="reviewTitle" data-testid="review-title">
                                    </label>
                                </div>
                                <label>{{ __('Your review') }}
                                    <textarea rows="5" maxlength="2000" wire:model="reviewBody" data-testid="review-body"></textarea>
                                </label>
                                @error('rating')<p class="err">{{ $message }}</p>@enderror
                                @error('reviewBody')<p class="err">{{ $message }}</p>@enderror
                                <button type="button" class="btn" wire:click="submitReview" data-testid="review-submit">{{ __('Save review') }}</button>
                            </section>
                        @else
                            <p class="muted" data-testid="reviews-not-eligible">{{ __('Follow this company or apply to one of its jobs to write a review.') }}</p>
                        @endif
                    </section>
                @else
                    <section data-testid="panel-people">
                        <h2>{{ __('People who list :name on their profile', ['name' => $company->name]) }}</h2>
                        @forelse($people as $person)
                            <article class="cp-person" wire:key="person-{{ $person->id }}">
                                <a href="{{ route('profile.public', ['slug' => $person->profile_slug]) }}">{{ $person->candidateProfile?->full_name ?: $person->name }}</a>
                                <p class="muted">{{ $person->candidateProfile?->headline ?: __('No headline') }}</p>
                            </article>
                        @empty
                            <p class="muted" data-testid="people-empty">{{ __('Nobody on this site lists this company yet. Profiles appear here only when their owner made the profile public.') }}</p>
                        @endforelse
                    </section>
                @endif
            </div>

            <aside class="cp-rail">
                <section class="cp-rail-card">
                    <h2>{{ __('Company facts') }}</h2>
                    <dl class="cp-dl">
                        @if($company->industry)<dt>{{ __('Industry') }}</dt><dd>{{ $company->industry }}</dd>@else<dt>{{ __('Industry') }}</dt><dd class="muted">{{ __('unknown') }}</dd>@endif
                        @if($company->employee_count)<dt>{{ __('Size') }}</dt><dd>{{ number_format($company->employee_count) }}</dd>@else<dt>{{ __('Size') }}</dt><dd class="muted">{{ __('unknown') }}</dd>@endif
                        @if($company->country)<dt>{{ __('HQ') }}</dt><dd>{{ collect([$company->city, $company->country])->filter()->implode(', ') }}</dd>@else<dt>{{ __('HQ') }}</dt><dd class="muted">{{ __('unknown') }}</dd>@endif
                        <dt>{{ __('Open jobs') }}</dt><dd>{{ number_format($openJobsCount) }}</dd>
                        <dt>{{ __('Followers') }}</dt><dd>{{ number_format($followerCount) }}</dd>
                    </dl>
                </section>

                @if($similar->isNotEmpty())
                    <section class="cp-rail-card" data-testid="similar-companies">
                        <h2>{{ __('Similar companies') }}</h2>
                        <ul class="cp-similar">
                            @foreach($similar as $s)
                                <li>
                                    <a href="{{ route('companies.show', $s) }}">{{ $s->name }}</a>
                                    <span class="muted">{{ trans_choice(':count job|:count jobs', $s->open_jobs_count, ['count' => $s->open_jobs_count]) }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif
            </aside>
        </div>

        <footer class="cp-prov">
        @if($company->last_verified_at)
            <p class="muted cp-verified" data-testid="company-last-verified">{{ __('Last verified') }} {{ \App\Support\Dates::format($company->last_verified_at) }}</p>
        @endif
            <h2 class="cp-prov-title">{{ __('Where this came from') }}</h2>
            <p class="muted cp-sources" data-testid="company-sources">
                @if($company->wikidata_qid)<a href="https://www.wikidata.org/wiki/{{ $company->wikidata_qid }}" target="_blank" rel="noopener noreferrer nofollow">{{ __('Wikidata') }} {{ $company->wikidata_qid }}</a> {{ __('(CC0)') }}@else {{ __('Wikidata:') }} {{ __('not checked') }}@endif
                &middot; @if($company->lei)<a href="https://search.gleif.org/#/record/{{ $company->lei }}" target="_blank" rel="noopener noreferrer nofollow">{{ __('GLEIF') }} {{ $company->lei }}</a> {{ __('(CC0)') }}@else {{ __('GLEIF:') }} {{ __('not checked') }}@endif
                @if($company->ch_number) &middot; <a href="https://find-and-update.company-information.service.gov.uk/company/{{ $company->ch_number }}" target="_blank" rel="noopener noreferrer nofollow">{{ __('Companies House') }} {{ $company->ch_number }}</a>@endif
                @if($company->sec_cik) &middot; <a href="https://www.sec.gov/cgi-bin/browse-edgar?action=getcompany&CIK={{ $company->sec_cik }}" target="_blank" rel="noopener noreferrer nofollow">{{ __('SEC EDGAR CIK') }} {{ $company->sec_cik }}</a>@endif
                @if($company->fr_siren) &middot; <a href="https://annuaire-entreprises.data.gouv.fr/entreprise/{{ $company->fr_siren }}" target="_blank" rel="noopener noreferrer nofollow">{{ __('SIREN') }} {{ $company->fr_siren }}</a>@endif
                @if($company->no_orgnr) &middot; <a href="https://virksomhet.brreg.no/nb/oppslag/enheter/{{ $company->no_orgnr }}" target="_blank" rel="noopener noreferrer nofollow">{{ __('Brønnøysund') }} {{ $company->no_orgnr }}</a>@endif
                @if($company->fi_ytunnus) &middot; <a href="https://tietopalvelu.ytj.fi/yritys/{{ $company->fi_ytunnus }}" target="_blank" rel="noopener noreferrer nofollow">{{ __('YTJ') }} {{ $company->fi_ytunnus }}</a> {{ __('(CC BY 4.0)') }}@endif
            </p>
            <p class="muted" data-testid="company-honesty">{{ __('Compiled from the sources above and not guaranteed complete or current; the linked registry pages are the authoritative record.') }}</p>
        </footer>
    </article>
</div>
