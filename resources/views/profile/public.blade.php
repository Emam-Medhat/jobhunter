<x-layouts.public :title="($displayName).' - '.__('Profile')" :description="$headline ?: __('Public profile')">
    @if($isOwner)
        <div class="pp-owner">
            <span>{{ __('This is how your public profile looks to anyone with the link.') }}</span>
            <a href="{{ route('profile') }}" class="btn secondary">{{ __('Edit profile') }}</a>
        </div>
    @endif

    <article class="pp-card">
        <div class="pp-cover" @if($coverUrl) style="background-image:url('{{ $coverUrl }}')" @endif aria-hidden="true"></div>
        <div class="pp-head">
            @if($avatarUrl)
                <img class="pp-avatar" src="{{ $avatarUrl }}" alt="{{ $displayName }}" width="112" height="112">
            @else
                <span class="pp-avatar pp-avatar-initial" aria-hidden="true">{{ mb_strtoupper(mb_substr($displayName, 0, 1)) }}</span>
            @endif
            <div class="pp-identity">
                <h1>{{ $displayName }}</h1>
                @if($headline)<p class="pp-headline">{{ $headline }}</p>@endif
                <p class="pp-meta">
                    @if($location)<span>{{ $location }}</span>@endif
                    @if($memberSince)<span>{{ __('Member since') }} {{ $memberSince->format('F Y') }}</span>@endif
                </p>
                @if($links->isNotEmpty())
                    <p class="pp-links">
                        @foreach($links as $label => $url)
                            <a class="chip" href="{{ $url }}" target="_blank" rel="noopener noreferrer nofollow">{{ $label }}</a>
                        @endforeach
                    </p>
                @endif
            </div>
        </div>

        @if(filled($about))
            <section class="pp-section">
                <h2>{{ __('About') }}</h2>
                <p class="pp-text">{!! nl2br(e($about)) !!}</p>
            </section>
        @endif

        @if($experiences->isNotEmpty())
            <section class="pp-section">
                <h2>{{ __('Experience') }}</h2>
                <ul class="pp-timeline">
                    @foreach($experiences as $e)
                        <li>
                            <strong>{{ $e->title }}</strong>
                            <span class="pp-sub">{{ $e->company }}@if($e->location) - {{ $e->location }}@endif</span>
                            <span class="pp-when">{{ $e->start_date?->format('M Y') }}@if($e->start_date) - @endif{{ $e->is_current ? __('Present') : ($e->end_date?->format('M Y') ?? '') }}</span>
                            @if(filled($e->description))<p class="pp-text">{!! nl2br(e($e->description)) !!}</p>@endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if($educations->isNotEmpty())
            <section class="pp-section">
                <h2>{{ __('Education') }}</h2>
                <ul class="pp-timeline">
                    @foreach($educations as $e)
                        <li>
                            <strong>{{ $e->institution }}</strong>
                            <span class="pp-sub">{{ collect([$e->degree, $e->field_of_study])->filter()->implode(', ') }}</span>
                            <span class="pp-when">{{ collect([$e->start_year, $e->end_year])->filter()->implode(' - ') }}</span>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if($projects->isNotEmpty())
            <section class="pp-section">
                <h2>{{ __('Projects') }}</h2>
                <ul class="pp-timeline">
                    @foreach($projects as $p)
                        <li>
                            <strong>{{ $p->name }}</strong>
                            @php($projectUrl = \App\Http\Controllers\PublicProfileController::safeUrl($p->url))
                            @if($projectUrl)
                                <a class="pp-sub" href="{{ $projectUrl }}" target="_blank" rel="noopener noreferrer nofollow">{{ $projectUrl }}</a>
                            @endif
                            @if(filled($p->description))<p class="pp-text">{!! nl2br(e($p->description)) !!}</p>@endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if($certifications->isNotEmpty())
            <section class="pp-section">
                <h2>{{ __('Certifications') }}</h2>
                <ul class="pp-timeline">
                    @foreach($certifications as $c)
                        <li>
                            <strong>{{ $c->name }}</strong>
                            <span class="pp-sub">{{ $c->issuer }}</span>
                            <span class="pp-when">{{ $c->issued_on?->format('M Y') }}</span>
                            @php($certUrl = \App\Http\Controllers\PublicProfileController::safeUrl($c->credential_url))
                            @if($certUrl)
                                <a class="pp-sub" href="{{ $certUrl }}" target="_blank" rel="noopener noreferrer nofollow">{{ __('Show credential') }}</a>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if($skills->isNotEmpty())
            <section class="pp-section">
                <h2>{{ __('Skills') }}</h2>
                <p class="pp-chips">@foreach($skills as $s)<span class="chip">{{ $s }}</span>@endforeach</p>
            </section>
        @endif

        @if($languages->isNotEmpty())
            <section class="pp-section">
                <h2>{{ __('Languages') }}</h2>
                <p class="pp-chips">@foreach($languages as $l)<span class="chip">{{ $l['name'] }}@if($l['level']) - {{ ucfirst($l['level']) }}@endif</span>@endforeach</p>
            </section>
        @endif

        @if($experiences->isEmpty() && $educations->isEmpty() && $projects->isEmpty() && $certifications->isEmpty() && $skills->isEmpty() && ! filled($about))
            <p class="muted">{{ __('This profile has no sections filled in yet.') }}</p>
        @endif
    </article>
</x-layouts.public>
